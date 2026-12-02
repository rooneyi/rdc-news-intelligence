<?php

declare(strict_types=1);

namespace App\Application\Veille;

use App\Domain\Article\Article;
use App\Domain\Rdc\RdcCatalog;
use App\Domain\Veille\AlertLog;
use App\Domain\Veille\Notifier;
use App\Domain\Veille\WatchRuleRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Compare un article fraîchement enrichi aux règles de veille et envoie les alertes.
 * Garde-fous : une seule alerte par (règle, article) et un plafond horaire par règle.
 */
final class AlertDispatcher
{
    public function __construct(
        private readonly WatchRuleRepository $rules,
        private readonly AlertLog $log,
        private readonly Notifier $notifier,
        #[Autowire('%env(default:veille_default_max_per_hour:int:VEILLE_ALERT_MAX_PER_HOUR)%')]
        private readonly int $maxPerHour = 6,
    ) {
    }

    /** @return int nombre d'alertes envoyées */
    public function dispatch(Article $article): int
    {
        if (null === $article->id()) {
            return 0;
        }
        $sent = 0;
        foreach ($this->rules->active() as $rule) {
            if (null === $rule->id() || !$rule->matches($article)) {
                continue;
            }
            if ($this->log->exists($rule->id(), $article->id())) {
                continue;
            }
            $now = new \DateTimeImmutable();
            if ($this->log->countSince($rule->id(), $now->modify('-1 hour')) >= $this->maxPerHour) {
                $this->log->record($rule->id(), $article->id(), 'throttled');
                continue;
            }
            $ok = $this->notifier->send(
                $rule->channel(),
                $rule->target(),
                self::format($rule->name(), $article, in_array($rule->channel(), ['whatsapp', 'telegram'], true)),
                ['rule' => $rule->toArray(true), 'article' => $article->toArray()],
            );
            $this->log->record($rule->id(), $article->id(), $ok ? 'sent' : 'failed', $ok ? null : 'canal indisponible');
            if ($ok) {
                ++$sent;
                $rule->markTriggered($now);
                $this->rules->save($rule);
            }
        }

        return $sent;
    }

    public static function format(string $ruleName, Article $article, bool $withStop = true): string
    {
        $where = implode(', ', array_map(static fn ($c) => RdcCatalog::PROVINCES[$c]['name'] ?? $c, $article->provinces()));
        $what = implode(', ', array_map(static fn ($c) => RdcCatalog::THEMES[$c]['label'] ?? $c, $article->themes()));
        $date = $article->publishedAtDate()->format('d/m/Y H:i');
        $lines = [
            '🔔 Veille RDC — '.$ruleName,
            '*'.$article->title().'*',
            trim(('' !== $where ? '📍 '.$where.' · ' : '').('' !== $what ? '🏷 '.$what.' · ' : '').'🗓 '.$date),
            ($article->sourceId() ?? 'source').' : '.($article->link() ?? ''),
        ];
        if ('high' === $article->sensitivity()) {
            $lines[] = 'Sujet sensible : vérifiez la date et recoupez avec les sources officielles.';
        }
        if ($withStop) {
            $lines[] = 'Répondez STOP pour arrêter vos alertes.';
        }

        return implode("\n", $lines);
    }
}
