import { createFileRoute, Link } from '@tanstack/react-router'
import { useEffect, useMemo, useState } from 'react'
import { AppShell } from '#/components/AppShell'
import { LogoMark } from '#/components/site/Logo'
import { formatDateFr } from '#/features/articles/ArticleCard'
import { ProvinceTileMap } from '#/features/veille/ProvinceTileMap'
import {
  getArticles,
  getFacets,
  getMeta,
  getPublicStats,
  getSignals,
  type Signal,
  type Facets,
  type Meta,
  type ProvinceStat,
  type PublicStats,
  type VeilleArticle,
} from '#/lib/api'

export const Route = createFileRoute('/')({ component: Home })

const AUDIENCES = ['ONG et humanitaires', 'Rédactions et radios', 'Entreprises minières', 'Ambassades', 'Institutions', 'Chercheurs']

function Home() {
  const [stats, setStats] = useState<PublicStats | null>(null)
  const [latest, setLatest] = useState<VeilleArticle[]>([])
  const [facets, setFacets] = useState<Facets | null>(null)
  const [meta, setMeta] = useState<Meta | null>(null)
  const [signals, setSignals] = useState<Signal[]>([])

  useEffect(() => {
    getPublicStats().then(setStats).catch(() => undefined)
    getArticles({ limit: 3 }).then((r) => setLatest(r.items)).catch(() => undefined)
    getFacets(30).then(setFacets).catch(() => undefined)
    getMeta().then(setMeta).catch(() => undefined)
    getSignals(3).then((r) => setSignals(r.items)).catch(() => undefined)
  }, [])

  const provinceNames = useMemo(() => Object.fromEntries((meta?.provinces ?? []).map((p) => [p.code, p.name])), [meta])
  const themeLabels = useMemo(() => Object.fromEntries((meta?.themes ?? []).map((t) => [t.code, t.label])), [meta])
  const sourceNames = useMemo(() => Object.fromEntries((meta?.sources ?? []).map((s) => [s.id, s.name])), [meta])
  const mapStats: ProvinceStat[] = useMemo(
    () =>
      (meta?.provinces ?? []).map((p) => ({
        code: p.code,
        name: p.name,
        capital: p.capital,
        region: p.region,
        total: facets?.provinces.find((f) => f.code === p.code)?.count ?? 0,
        high: 0,
        previous: 0,
        delta: 0,
        themes: {},
        topTheme: null,
      })),
    [meta, facets],
  )

  return (
    <AppShell bare>
      {/* Hero */}
      <section className="mx-auto max-w-4xl px-5 pb-16 pt-20 text-center md:pt-24">
        <Link to="/" hash="veille" className="inline-flex items-center gap-2 text-[15px] font-medium no-underline">
          Découvrez la veille par province <span aria-hidden>→</span>
        </Link>
        <h1 className="display-title rise-in mt-8 text-[44px] leading-[1.05] md:text-[72px]">
          Suivez l’actualité de la RDC, province par province
        </h1>
        <p className="mx-auto mt-7 max-w-2xl text-lg leading-8 text-[var(--ink-soft)] md:text-xl md:leading-9">
          Retrouvez les articles de la presse nationale, provinciale et internationale, classés par province, thème et
          langue. Créez des alertes et recevez une note de veille chaque semaine.
        </p>
        <div className="mt-9 flex flex-wrap items-center justify-center gap-4">
          <Link to="/articles" className="rounded-md bg-[var(--brand)] px-5 py-3 text-[15px] font-medium text-[var(--on-brand)] no-underline hover:bg-[var(--brand-hover)]">
            Parcourir les articles
          </Link>
          <Link to="/" hash="veille" className="px-3 py-3 text-[15px] font-medium no-underline">
            Découvrir les alertes
          </Link>
        </div>
      </section>

      {/* Aperçu produit, alimenté par les vrais derniers articles */}
      <section className="mx-auto max-w-6xl px-5" aria-label="Aperçu de l’espace articles">
        <div className="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-2 shadow-[0_30px_60px_-30px_rgba(0,0,0,0.25)]">
          <div className="flex items-center gap-2 border-b border-[var(--line)] px-3 py-2 text-xs text-[var(--ink-soft)]">
            <span className="flex gap-1.5" aria-hidden>
              <span className="h-2.5 w-2.5 rounded-full bg-[#ff5f57]" />
              <span className="h-2.5 w-2.5 rounded-full bg-[#febc2e]" />
              <span className="h-2.5 w-2.5 rounded-full bg-[#28c840]" />
            </span>
            Suivre et vérifier l’actualité d’une province
          </div>
          <div className="grid md:grid-cols-[200px_minmax(0,1fr)]">
            <div className="hidden border-r border-[var(--line)] bg-[var(--paper)] p-4 md:block">
              <div className="flex items-center gap-2">
                <LogoMark size={22} />
                <span className="text-xs font-semibold leading-tight">
                  RDC News
                  <br />
                  <span className="font-normal text-[var(--ink-soft)]">Veille</span>
                </span>
              </div>
              <p className="mt-6 text-[11px] text-[var(--ink-soft)]">Vos contenus</p>
              <ul className="mt-2 flex flex-col gap-1 text-xs">
                <li className="rounded bg-[var(--brand)] px-2 py-1.5 text-[var(--on-brand)]">Articles</li>
                <li className="px-2 py-1.5">Carte des provinces</li>
                <li className="px-2 py-1.5">Alertes</li>
                <li className="px-2 py-1.5">Note de veille</li>
              </ul>
            </div>
            <div className="min-w-0 p-4 md:p-6">
              <div className="flex h-10 items-center rounded-md border border-[var(--line)] px-3 text-sm text-[var(--ink-soft)]">Nord-Kivu</div>
              <div className="mt-4 flex gap-2 text-[11px]">
                <span className="rounded-full border border-[var(--line)] px-2 py-1">Province : toutes</span>
                <span className="rounded-full border border-[var(--line)] px-2 py-1">Période : 7 jours</span>
              </div>
              <div className="mt-2">
                {latest.length === 0 ? (
                  <p className="py-8 text-sm text-[var(--ink-soft)]">Les derniers articles collectés s’afficheront ici.</p>
                ) : (
                  latest.map((a) => (
                    <div key={a.id} className="border-b border-[var(--line)] py-4 last:border-b-0">
                      <div className="flex flex-wrap items-center gap-2 text-[11px]">
                        <span className="rounded bg-[var(--paper-deep)] px-1.5 py-0.5">Article</span>
                        {a.sensitivity === 'high' ? <span className="rounded bg-[var(--warn-bg)] px-1.5 py-0.5 text-[var(--warn-ink)]">Sujet sensible</span> : null}
                        <span className="text-[var(--ink-soft)]">{formatDateFr(a.publishedAt ?? a.collectedAt)}</span>
                      </div>
                      <p className="mt-2 text-sm text-[var(--brand)]">{a.title}</p>
                      <p className="mt-1 line-clamp-2 text-xs leading-5 text-[var(--ink-body)]">{a.excerpt}</p>
                      <p className="mt-2 text-[11px] text-[var(--ink-soft)]">
                        {[a.sourceId ? sourceNames[a.sourceId] ?? a.sourceId : null, ...a.provinces.map((p) => provinceNames[p] ?? p), ...a.themes.map((t) => themeLabels[t] ?? t)]
                          .filter(Boolean)
                          .join('  ·  ')}
                      </p>
                    </div>
                  ))
                )}
              </div>
            </div>
          </div>
        </div>
      </section>

      {/* Signaux de la semaine, calculés en direct */}
      {signals.length ? (
        <section className="mx-auto max-w-6xl px-5 pt-20" aria-labelledby="signaux-titre">
          <div className="flex flex-wrap items-end justify-between gap-4">
            <h2 id="signaux-titre" className="display-title text-3xl md:text-4xl">
              Cette semaine, <span className="text-[var(--ink-soft)]">ce qui monte.</span>
            </h2>
            <Link to="/signaux" className="text-[15px] font-medium no-underline">Tous les signaux →</Link>
          </div>
          <div className="mt-8 grid gap-px overflow-hidden rounded-xl border border-[var(--line)] bg-[var(--line)] md:grid-cols-3">
            {signals.map((s) => (
              <Link
                key={`${s.province}-${s.theme}`}
                to="/articles"
                search={{ province: s.province, theme: s.theme ?? undefined, days: 7 }}
                className="flex flex-col gap-2 bg-[var(--surface)] p-6 no-underline hover:bg-[var(--paper)]"
              >
                <span className="text-[13px] text-[var(--ink-soft)]">{s.level === 'nouveau' ? 'Sujet nouveau' : 'Hausse de la couverture'}</span>
                <span className="text-lg font-semibold tracking-tight">{s.provinceName}{s.themeLabel ? ` · ${s.themeLabel}` : ''}</span>
                <span className="text-[15px] text-[var(--ink-soft)]">
                  <span className="display-title text-3xl text-[var(--ink)] tabular-nums">{s.count}</span> articles, contre {s.expected.toLocaleString('fr-FR')} habituellement
                </span>
              </Link>
            ))}
          </div>
        </section>
      ) : null}

      {/* Publics */}
      <section id="publics" className="mx-auto max-w-6xl scroll-mt-24 px-5 py-20 text-center">
        <p className="text-[15px] text-[var(--ink-soft)]">Une même plateforme pour suivre, vérifier et anticiper l’actualité congolaise.</p>
        <ul className="mt-6 flex flex-wrap items-center justify-center gap-x-10 gap-y-3 text-lg font-medium">
          {AUDIENCES.map((a) => (
            <li key={a}>{a}</li>
          ))}
        </ul>
      </section>

      {/* Problème + fonctionnalités */}
      <section className="border-t border-[var(--line)]">
        <div className="mx-auto max-w-6xl px-5 py-24">
          <h2 className="display-title max-w-3xl text-4xl leading-tight md:text-5xl">
            Suivre ce qui se passe à Bunia ou à Kolwezi
            <span className="text-[var(--ink-soft)]"> ne devrait pas demander vingt onglets.</span>
          </h2>
          <div className="mt-10 grid gap-8 text-[17px] leading-8 text-[var(--ink-soft)] md:grid-cols-2">
            <p>
              L’information sur la RDC est éparpillée entre des dizaines de sites, de radios et de groupes WhatsApp, en
              français, en kiswahili ou en lingala. Une rumeur circule plus vite qu’un démenti.
            </p>
            <p>
              Parcourir chaque jour la presse nationale et provinciale ne garantit pas de voir l’article qui concerne
              votre zone d’intervention, ni de savoir s’il est récent et d’où il vient.
            </p>
          </div>
          <div className="mt-14 grid gap-x-10 gap-y-8 md:grid-cols-2">
            <Feature title="Classement par province.">
              Chaque article est rattaché aux provinces, villes et territoires qu’il mentionne, des 24 communes de Kinshasa aux territoires de l’Ituri.
            </Feature>
            <Feature title="Alertes.">
              Soyez prévenu sur WhatsApp ou dans vos outils dès qu’un article touche votre province, votre thème ou vos mots-clés.
            </Feature>
            <Feature title="Langues nationales.">
              Articles et questions en français, kiswahili, lingala, tshiluba ou kikongo, reconnus et rapprochés du corpus francophone.
            </Feature>
            <Feature title="Signaux et angles morts.">
              Les hausses anormales de couverture sont détectées automatiquement, et les provinces que personne ne couvre sont signalées.
            </Feature>
            <Feature title="Acteurs et rumeurs.">
              Suivez la place des groupes armés, institutions et organisations dans l’actualité, et les questions qui reviennent sur WhatsApp.
            </Feature>
            <Feature title="Recoupement et flux RSS.">
              Chaque article indique combien de médias rapportent le même fait ; chaque sélection se reprend en flux RSS, pour une radio ou un site.
            </Feature>
            <Feature title="Note de veille.">
              Chaque semaine, les volumes par province, les sujets sensibles à suivre et une synthèse sourcée des faits rapportés.
            </Feature>
          </div>
        </div>
      </section>

      {/* Chiffres */}
      <section className="bg-[var(--paper)]" aria-labelledby="chiffres">
        <div className="mx-auto grid max-w-6xl gap-12 px-5 py-20 md:grid-cols-2">
          <div>
            <h2 id="chiffres" className="display-title text-4xl leading-tight md:text-5xl">
              L’actualité congolaise,
              <br />
              <span className="text-[var(--ink-soft)]">collectée et classée.</span>
            </h2>
            <p className="mt-6 max-w-md text-[17px] leading-8 text-[var(--ink-soft)]">
              Nous lisons les flux des médias congolais et des sources d’autorité, et classons chaque article dès sa
              publication.
            </p>
          </div>
          <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-[var(--line)] bg-[var(--line)]">
            <Stat label="Articles collectés" value={stats?.articles} />
            <Stat label="Sources suivies" value={stats?.sources} />
            <Stat label="Provinces couvertes" value={stats?.provinces} />
            <Stat label="Langues reconnues" value={stats?.langs} />
          </dl>
        </div>
      </section>

      {/* Veille */}
      <section id="veille" className="scroll-mt-24 border-t border-[var(--line)]">
        <div className="mx-auto max-w-6xl px-5 py-24">
          <h2 className="display-title max-w-3xl text-4xl leading-tight md:text-5xl">
            Une plateforme pensée
            <br />
            <span className="text-[var(--ink-soft)]">pour automatiser votre veille.</span>
          </h2>
          <p className="mt-6 max-w-2xl text-[17px] leading-8 text-[var(--ink-soft)]">
            Choisissez vos provinces et vos thèmes. Retrouvez les articles correspondants dans votre espace de veille,
            recevez vos alertes sur WhatsApp ou dans Slack, Teams ou n8n.
          </p>
          <div className="mt-12 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <div className="rounded-xl border border-[var(--line)] bg-[var(--surface)] p-5">
              <p className="mb-4 text-sm font-medium">Articles par province, 30 derniers jours</p>
              {meta ? <ProvinceTileMap stats={mapStats} selected={null} onSelect={() => undefined} themeLabels={themeLabels} /> : null}
            </div>
            <div className="flex flex-col gap-8 text-[17px] leading-8 text-[var(--ink-soft)]">
              <p>
                <strong className="font-semibold text-[var(--ink)]">Fini le bruit.</strong> Une ONG à Bunia n’a pas
                besoin des mêmes articles qu’une entreprise à Kolwezi : chaque règle d’alerte combine provinces, thèmes
                et mots-clés.
              </p>
              <p>
                <strong className="font-semibold text-[var(--ink)]">Sujets sensibles signalés.</strong> Santé, sécurité
                et humanitaire sont repérés et accompagnés des sources d’autorité (ministère de la Santé, OMS, OCHA,
                MONUSCO).
              </p>
              <p>
                <strong className="font-semibold text-[var(--ink)]">Une note chaque lundi.</strong> Volumes par province,
                évolution sur la semaine, articles à suivre : à lire en deux minutes ou à transférer à l’équipe.
              </p>
              <Link to="/veille" className="self-start rounded-md bg-[var(--brand)] px-5 py-3 text-[15px] font-medium text-[var(--on-brand)] no-underline hover:bg-[var(--brand-hover)]">
                Ouvrir l’espace veille
              </Link>
            </div>
          </div>
        </div>
      </section>

      {/* WhatsApp */}
      <section id="whatsapp" className="scroll-mt-24 bg-[var(--paper)]">
        <div className="mx-auto grid max-w-6xl items-center gap-12 px-5 py-24 lg:grid-cols-2">
          <div>
            <h2 className="display-title text-4xl leading-tight md:text-5xl">
              Une question ?
              <br />
              <span className="text-[var(--ink-soft)]">Posez-la sur WhatsApp, même en vocal.</span>
            </h2>
            <p className="mt-6 text-[17px] leading-8 text-[var(--ink-soft)]">
              Envoyez un message écrit ou vocal, en français, en kiswahili ou en lingala. La réponse résume les articles
              du corpus, avec leurs dates et leurs liens. Ce n’est pas un verdict : vous voyez d’où vient chaque
              information.
            </p>
            <ul className="mt-8 flex flex-col gap-3 text-[15px]">
              <Cmd code="SUIVRE Goma sécurité">alerte sur une province et un thème</Cmd>
              <Cmd code="FUATILIA Bukavu afya">la même chose en kiswahili</Cmd>
              <Cmd code="LANDA Kinshasa maponami">et en lingala</Cmd>
              <Cmd code="RÉSUMÉ Kinshasa">note des 7 derniers jours</Cmd>
              <Cmd code="STOP">arrêter ses alertes</Cmd>
            </ul>
          </div>
          <div className="mx-auto w-full max-w-sm rounded-[28px] border border-[var(--line)] bg-[#efeae2] p-4 shadow-[0_30px_60px_-30px_rgba(0,0,0,0.3)]" aria-label="Exemple de conversation WhatsApp">
            <Bubble me>🎙️ Message vocal · 0:06</Bubble>
            <Bubble>🎙️ J’ai compris (ln) : « Ezali solo ete bitumba ezali na Rutshuru ? »</Bubble>
            <Bubble>
              Selon Radio Okapi (13 nov.), des affrontements ont opposé le M23 aux FARDC dans le territoire de Rutshuru.
              Plusieurs familles se sont déplacées vers Kiwanja.
              <br />
              <br />
              📚 Sources : 1. Radio Okapi — Rutshuru (13/11)
              <br />
              <br />
              ⚠️ Sujet de sécurité : la situation évolue vite ; ce résumé reflète les articles datés.
            </Bubble>
            <Bubble me>SUIVRE Rutshuru sécurité</Bubble>
            <Bubble>✅ Alerte créée : Nord-Kivu · Sécurité et conflits.</Bubble>
          </div>
        </div>
      </section>

      {/* Formules */}
      <section id="formules" className="scroll-mt-24 border-t border-[var(--line)]">
        <div className="mx-auto max-w-6xl px-5 py-24">
          <h2 className="display-title text-4xl leading-tight md:text-5xl">
            Une formule adaptée
            <br />
            <span className="text-[var(--ink-soft)]">à votre besoin de veille.</span>
          </h2>
          <div className="mt-12 grid gap-px overflow-hidden rounded-xl border border-[var(--line)] bg-[var(--line)] md:grid-cols-3">
            <Plan
              name="Citoyen"
              desc="Pour s’informer et vérifier une rumeur."
              price="Gratuit"
              cta={{ label: 'Parcourir les articles', to: '/articles' }}
              items={['Consultation des articles', 'Filtres par province et thème', 'Questions sur WhatsApp', 'Une alerte WhatsApp']}
            />
            <Plan
              name="Organisation"
              desc="Pour une ONG, une rédaction ou une entreprise."
              price="Sur abonnement"
              highlight
              cta={{ label: 'Ouvrir l’espace veille', to: '/veille' }}
              items={['Espace veille et carte des provinces', 'Alertes multiples (WhatsApp, webhook)', 'Note de veille hebdomadaire', 'Synthèse sourcée par province', 'Export de la note']}
            />
            <Plan
              name="Sur mesure"
              desc="Pour un accès adapté à votre organisation."
              price="Sur devis"
              cta={{ label: 'Nous écrire', to: '/', hash: 'methode' }}
              items={['Sources dédiées (radios, communiqués)', 'Accès API', 'Plusieurs équipes', 'Accompagnement']}
            />
          </div>
        </div>
      </section>

      {/* Méthode */}
      <section id="methode" className="scroll-mt-24 bg-[var(--paper)]">
        <div className="mx-auto max-w-3xl px-5 py-20">
          <h2 className="text-2xl font-semibold tracking-tight">Méthode et limites</h2>
          <ul className="mt-6 flex list-disc flex-col gap-3 pl-5 text-[15px] leading-7 text-[var(--ink-soft)]">
            <li>Le classement (province, thème, langue) est automatique et explicable ; il peut se tromper sur un texte très court.</li>
            <li>Les volumes par province reflètent la couverture médiatique, pas l’intensité réelle des événements.</li>
            <li>Les réponses WhatsApp résument des articles datés et citent leurs sources ; elles ne remplacent pas les communiqués officiels.</li>
            <li>Les numéros WhatsApp ne sont conservés que pour les alertes, et STOP les désactive.</li>
          </ul>
        </div>
      </section>

      {/* Appel final */}
      <section className="border-t border-[var(--line)]">
        <div className="mx-auto max-w-3xl px-5 py-24 text-center">
          <h2 className="display-title text-4xl md:text-5xl">Commencez par votre province</h2>
          <p className="mt-5 text-[17px] text-[var(--ink-soft)]">Consultez les articles sans compte. Les alertes et la note de veille sont dans l’espace veille.</p>
          <div className="mt-8 flex flex-wrap justify-center gap-4">
            <Link to="/articles" className="rounded-md bg-[var(--brand)] px-5 py-3 text-[15px] font-medium text-[var(--on-brand)] no-underline hover:bg-[var(--brand-hover)]">
              Parcourir les articles
            </Link>
            <Link to="/veille" className="rounded-md border border-[var(--line)] px-5 py-3 text-[15px] font-medium no-underline hover:bg-[var(--paper)]">
              Espace veille
            </Link>
          </div>
        </div>
      </section>
    </AppShell>
  )
}

function Feature({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <p className="text-[17px] leading-8 text-[var(--ink-soft)]">
      <strong className="font-semibold text-[var(--ink)]">{title}</strong> {children}
    </p>
  )
}

function Stat({ label, value }: { label: string; value?: number }) {
  return (
    <div className="flex flex-col gap-2 bg-[var(--surface)] p-6">
      <dt className="text-sm text-[var(--ink-soft)]">{label}</dt>
      <dd className="display-title text-4xl tabular-nums">{value === undefined ? '—' : value.toLocaleString('fr-FR')}</dd>
    </div>
  )
}

function Cmd({ code, children }: { code: string; children: React.ReactNode }) {
  return (
    <li className="flex flex-wrap items-baseline gap-3">
      <code className="rounded bg-[var(--surface)] px-2 py-1 font-mono text-[13px] ring-1 ring-[var(--line)]">{code}</code>
      <span className="text-[var(--ink-soft)]">{children}</span>
    </li>
  )
}

function Bubble({ children, me = false }: { children: React.ReactNode; me?: boolean }) {
  return (
    <div className={`mb-2 flex ${me ? 'justify-end' : 'justify-start'}`}>
      <p className={`max-w-[85%] rounded-lg px-3 py-2 text-[13px] leading-5 shadow-sm ${me ? 'bg-[#d9fdd3]' : 'bg-[var(--surface)]'}`}>{children}</p>
    </div>
  )
}

function Plan({
  name,
  desc,
  price,
  items,
  cta,
  highlight = false,
}: {
  name: string
  desc: string
  price: string
  items: string[]
  cta: { label: string; to: string; hash?: string }
  highlight?: boolean
}) {
  return (
    <div className="flex flex-col gap-6 bg-[var(--surface)] p-7">
      <div>
        <p className="text-[15px] font-semibold">{name}</p>
        <p className="mt-1 text-sm text-[var(--ink-soft)]">{desc}</p>
      </div>
      <p className="display-title text-3xl">{price}</p>
      <Link
        to={cta.to}
        hash={cta.hash}
        className={`rounded-md px-4 py-2.5 text-center text-sm font-medium no-underline ${
          highlight ? 'bg-[var(--brand)] text-[var(--on-brand)] hover:bg-[var(--brand-hover)]' : 'border border-[var(--line)] hover:bg-[var(--paper)]'
        }`}
      >
        {cta.label}
      </Link>
      <ul className="flex flex-col gap-2.5 text-sm">
        {items.map((i) => (
          <li key={i} className="flex gap-2">
            <span aria-hidden className="text-[var(--brand)]">✓</span>
            {i}
          </li>
        ))}
      </ul>
    </div>
  )
}
