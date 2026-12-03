<?php

declare(strict_types=1);

namespace App\Application\Veille;

use App\Application\Messaging\Gateways;
use App\Domain\Article\Article;
use App\Domain\Port\MlClientInterface;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Source\SourceRepository;
use App\Domain\Veille\VeilleReadModel;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;

/**
 * Notes de veille rédigées par le modèle de langage : une par province active et une nationale,
 * renouvelées chaque jour, publiées sur le site et envoyées aux abonnés WhatsApp/Telegram (NOTE …).
 */
final class VeilleNotes
{
    public const NATIONAL = 'RDC';
    public const DAYS = 3;

    /** Articles minimum sur la période pour rédiger une note de province. */
    public const MIN_ARTICLES = 3;

    /** Âge à partir duquel une note est renouvelée. */
    public const REFRESH_HOURS = 20;

    public function __construct(
        private readonly Connection $db,
        private readonly VeilleReadModel $read,
        private readonly SourceRepository $sources,
        private readonly MlClientInterface $ml,
        private readonly Gateways $gateways,
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function scopeName(string $scope): string
    {
        return self::NATIONAL === $scope ? 'RDC (national)' : (RdcCatalog::PROVINCES[$scope]['name'] ?? $scope);
    }

    /** @return array{scope: string, name: string, text: string, days: int, createdAt: string, articles: list<array<string, mixed>>}|null */
    public function latest(string $scope): ?array
    {
        $row = $this->db->fetchAssociative('SELECT scope, days, text, article_ids, created_at FROM veille_notes WHERE scope = :s ORDER BY created_at DESC LIMIT 1', ['s' => strtoupper($scope)]);
        if (false === $row) {
            return null;
        }
        $ids = json_decode((string) $row['article_ids'], true) ?: [];
        $articles = [] === $ids ? [] : $this->db->fetchAllAssociative(
            'SELECT id, title, source_id, link, published_at FROM articles WHERE id IN (?) ORDER BY published_at DESC',
            [$ids],
            [\Doctrine\DBAL\ArrayParameterType::INTEGER],
        );

        return [
            'scope' => (string) $row['scope'],
            'name' => self::scopeName((string) $row['scope']),
            'text' => (string) $row['text'],
            'days' => (int) $row['days'],
            'createdAt' => (string) $row['created_at'],
            'articles' => $articles,
        ];
    }

    /** @return list<array{scope: string, name: string, createdAt: string}> */
    public function index(): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT DISTINCT ON (scope) scope, created_at FROM veille_notes ORDER BY scope, created_at DESC');

        return array_map(static fn (array $r): array => ['scope' => (string) $r['scope'], 'name' => self::scopeName((string) $r['scope']), 'createdAt' => (string) $r['created_at']], $rows);
    }

    /**
     * Rédige les notes arrivées à échéance (au plus $max par appel) puis les envoie aux abonnés.
     *
     * @return array{written: int, sent: int, error?: string}
     */
    public function refreshDue(int $max = 2): array
    {
        $pause = $this->cache->getItem('veille_notes_pause');
        if ($pause->isHit()) {
            return ['written' => 0, 'sent' => 0, 'error' => 'pause'];
        }
        $since = new \DateTimeImmutable('-'.self::DAYS.' days');
        $written = 0;
        foreach (array_merge([self::NATIONAL], array_keys(RdcCatalog::PROVINCES)) as $scope) {
            if ($written >= $max) {
                break;
            }
            $last = $this->db->fetchOne('SELECT MAX(created_at) FROM veille_notes WHERE scope = :s', ['s' => $scope]);
            if (false !== $last && null !== $last && new \DateTimeImmutable((string) $last) > new \DateTimeImmutable('-'.self::REFRESH_HOURS.' hours')) {
                continue;
            }
            $feed = $this->read->feed(self::NATIONAL === $scope ? [] : [$scope], [], null, null, $since, null, 60, 0, 'date');
            if ($feed['total'] < (self::NATIONAL === $scope ? 5 : self::MIN_ARTICLES)) {
                continue;
            }
            $result = $this->write($scope, self::pick($feed['items']));
            if (!$result) {
                $pause->set(1);
                $pause->expiresAfter(900);
                $this->cache->save($pause);

                return ['written' => $written, 'sent' => $this->dispatch(), 'error' => 'modèle indisponible'];
            }
            ++$written;
        }

        return ['written' => $written, 'sent' => $this->dispatch()];
    }

    /**
     * Les articles qui comptent pour la population : thèmes sensibles d'abord (sécurité, santé, humanitaire),
     * puis politique, économie, justice ; les articles sans thème (sport, people) seulement à défaut.
     *
     * @param list<Article> $articles
     *
     * @return list<Article>
     */
    public static function pick(array $articles, int $max = 8): array
    {
        $scored = [];
        foreach ($articles as $i => $a) {
            $score = ('high' === $a->sensitivity() ? 3 : 0) + ([] !== $a->themes() ? 2 : 0) + ([] !== $a->provinces() ? 1 : 0);
            $scored[] = [$score, -$i, $a];
        }
        usort($scored, static fn (array $x, array $y): int => [$y[0], $y[1]] <=> [$x[0], $x[1]]);
        $themed = array_values(array_filter($scored, static fn (array $x): bool => $x[0] >= 2));
        $chosen = \count($themed) >= 3 ? $themed : $scored;

        return array_map(static fn (array $x): Article => $x[2], \array_slice($chosen, 0, $max));
    }

    /** Garde la forme demandée : trois faits au plus, puis « À SURVEILLER ». */
    public static function tidy(string $text): string
    {
        $out = [];
        $facts = 0;
        $watch = false;
        foreach (preg_split('/\R/u', trim($text)) ?: [] as $line) {
            $l = trim($line);
            if ('' === $l) {
                continue;
            }
            if (preg_match('/^(À|A) SURVEILLER/iu', $l)) {
                $watch = true;
                $out[] = '';
                $out[] = 'À SURVEILLER';
                continue;
            }
            if (!$watch && preg_match('/^\d+[.)]/u', $l)) {
                if (++$facts > 3) {
                    continue;
                }
            }
            $out[] = $l;
        }

        return trim(implode("\n", $out));
    }

    /** @param list<Article> $articles */
    public function write(string $scope, array $articles): bool
    {
        $names = [];
        foreach ($this->sources->all() as $s) {
            $names[$s->id()] = $s->name();
        }
        $items = array_map(static fn (Article $a): array => [
            'title' => mb_substr($a->title(), 0, 300),
            'source' => $names[(string) $a->sourceId()] ?? (string) $a->sourceId(),
            'date' => $a->publishedAtDate()->format('Y-m-d'),
            'text' => mb_substr($a->content(), 0, 1200),
        ], $articles);
        $res = $this->ml->summarize('digest', $items, 'fr', self::scopeName($scope), self::DAYS);
        $text = self::tidy((string) ($res['text'] ?? ''));
        if (isset($res['error']) || '' === $text) {
            return false;
        }
        $this->db->executeStatement(
            'INSERT INTO veille_notes (scope, days, lang, text, article_ids, created_at) VALUES (:s, :d, :l, :t, :ids, :now)',
            ['s' => $scope, 'd' => self::DAYS, 'l' => 'fr', 't' => $text, 'ids' => json_encode(array_values(array_filter(array_map(static fn (Article $a) => $a->id(), $articles)))), 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')],
        );

        return true;
    }

    public function subscribe(string $channel, string $target, string $scope, string $lang = 'fr'): void
    {
        $this->db->executeStatement(
            'INSERT INTO note_subscriptions (channel, target, scope, lang, created_at) VALUES (:c, :t, :s, :l, :now) ON CONFLICT (channel, target, scope) DO NOTHING',
            ['c' => $channel, 't' => $target, 's' => $scope, 'l' => $lang, 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')],
        );
    }

    public function unsubscribeAll(string $channel, string $target): int
    {
        return (int) $this->db->executeStatement('DELETE FROM note_subscriptions WHERE channel = :c AND target = :t', ['c' => $channel, 't' => $target]);
    }

    /** @return list<string> */
    public function subscriptions(string $channel, string $target): array
    {
        return array_map('strval', $this->db->fetchFirstColumn('SELECT scope FROM note_subscriptions WHERE channel = :c AND target = :t ORDER BY scope', ['c' => $channel, 't' => $target]));
    }

    /** Texte d'une note pour la messagerie. */
    public function toMessage(array $note): string
    {
        $lines = [sprintf('📰 Note de veille — %s (%d derniers jours)', $note['name'], $note['days']), '', $note['text'], ''];
        foreach (array_slice($note['articles'], 0, 4) as $a) {
            $lines[] = '• '.mb_strimwidth((string) $a['title'], 0, 90, '…').' '.$a['link'];
        }
        $lines[] = '';
        $lines[] = 'Rédigée par l’IA à partir des articles cités. STOP pour arrêter.';

        return implode("\n", $lines);
    }

    /** Envoie la dernière note de chaque abonnement qui ne l'a pas encore reçue. */
    public function dispatch(): int
    {
        $subs = $this->db->fetchAllAssociative('SELECT id, channel, target, scope, last_sent_at FROM note_subscriptions');
        $sent = 0;
        foreach ($subs as $sub) {
            $note = $this->latest((string) $sub['scope']);
            if (null === $note || (null !== $sub['last_sent_at'] && (string) $sub['last_sent_at'] >= $note['createdAt'])) {
                continue;
            }
            $ok = $this->gateways->for((string) $sub['channel'])->sendText((string) $sub['target'], $this->toMessage($note));
            if ($ok) {
                $this->db->executeStatement('UPDATE note_subscriptions SET last_sent_at = :now WHERE id = :id', ['id' => $sub['id'], 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);
                ++$sent;
            } else {
                $this->logger->warning('[Veille] note non envoyée', ['channel' => $sub['channel'], 'scope' => $sub['scope']]);
            }
        }

        return $sent;
    }
}
