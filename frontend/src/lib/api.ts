const API_BASE =
  (import.meta.env.VITE_API_BASE_URL as string | undefined)?.replace(/\/$/, '') ||
  'http://127.0.0.1:8080'

const ADMIN_TOKEN_KEY = 'rdc_admin_token'

export function getApiBase(): string {
  return API_BASE
}

export function getAdminToken(): string | null {
  if (typeof sessionStorage === 'undefined') return null
  return sessionStorage.getItem(ADMIN_TOKEN_KEY)
}

export function setAdminToken(token: string): void {
  sessionStorage.setItem(ADMIN_TOKEN_KEY, token)
}

export function clearAdminToken(): void {
  sessionStorage.removeItem(ADMIN_TOKEN_KEY)
  sessionStorage.removeItem(ADMIN_EMAIL_KEY)
}

const ADMIN_EMAIL_KEY = 'rdc_admin_email'

export function getAdminEmail(): string | null {
  if (typeof sessionStorage === 'undefined') return null
  return sessionStorage.getItem(ADMIN_EMAIL_KEY)
}

export type LoginResult = { token: string; user: { email: string; roles: string[] }; expiresAt: string }

/** Connexion par e-mail et mot de passe ; la session (12 h) vit dans l'onglet, jamais dans le stockage durable. */
export async function login(email: string, password: string): Promise<LoginResult> {
  const res = await fetch(`${API_BASE}/api/v1/auth/login`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, password }),
    cache: 'no-store',
  })
  if (!res.ok) throw new Error(await readError(res))
  const data = (await res.json()) as LoginResult
  setAdminToken(data.token)
  sessionStorage.setItem(ADMIN_EMAIL_KEY, data.user.email)
  return data
}

export async function logout(): Promise<void> {
  const token = getAdminToken()
  clearAdminToken()
  if (!token) return
  await fetch(`${API_BASE}/api/v1/auth/logout`, { method: 'POST', headers: { Authorization: `Bearer ${token}` } }).catch(() => undefined)
}

/** Session refusée par l'API (expirée, fermée) : retour à la page de connexion. */
function onUnauthorized(): never {
  clearAdminToken()
  if (typeof window !== 'undefined' && !window.location.pathname.startsWith('/admin/login')) {
    window.location.assign(`/admin/login?expired=1&next=${encodeURIComponent(window.location.pathname)}`)
  }
  throw new Error('Session expirée : reconnectez-vous.')
}

async function readError(res: Response): Promise<string> {
  const body = await res.json().catch(() => ({}))
  const data = body as { error?: string; detail?: string; message?: string }
  return data.error || data.detail || data.message || `Erreur ${res.status}`
}

export async function apiGet<T>(path: string, opts?: { admin?: boolean }): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (opts?.admin) {
    const token = getAdminToken()
    if (!token) throw new Error('Session admin manquante')
    headers.Authorization = `Bearer ${token}`
  }
  const res = await fetch(`${API_BASE}${path}`, { headers, cache: 'no-store' })
  if (res.status === 401 && opts?.admin) onUnauthorized()
  if (!res.ok) throw new Error(await readError(res))
  return res.json() as Promise<T>
}

export async function apiPostJson<T>(
  path: string,
  body: unknown,
  opts?: { admin?: boolean; method?: 'POST' | 'PUT' },
): Promise<T> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  }
  if (opts?.admin) {
    const token = getAdminToken()
    if (!token) throw new Error('Session admin manquante')
    headers.Authorization = `Bearer ${token}`
  }
  const res = await fetch(`${API_BASE}${path}`, {
    method: opts?.method ?? 'POST',
    headers,
    body: JSON.stringify(body),
  })
  if (res.status === 401 && opts?.admin) onUnauthorized()
  if (!res.ok) throw new Error(await readError(res))
  if (res.status === 204) return undefined as T
  const text = await res.text()
  if (!text) return undefined as T
  return JSON.parse(text) as T
}

/* ---------- Veille ---------- */

const VEILLE_TOKEN_KEY = 'rdc_veille_token'

/** Jeton client de veille ; à défaut, le jeton administrateur de la session. */
export function getVeilleToken(): string | null {
  if (typeof sessionStorage === 'undefined') return null
  return sessionStorage.getItem(VEILLE_TOKEN_KEY) || getAdminToken()
}

export function setVeilleToken(token: string): void {
  sessionStorage.setItem(VEILLE_TOKEN_KEY, token)
}

export function clearVeilleToken(): void {
  sessionStorage.removeItem(VEILLE_TOKEN_KEY)
}

export async function veilleGet<T>(path: string, params?: Record<string, string | number | undefined>): Promise<T> {
  const token = getVeilleToken()
  if (!token) throw new Error('Jeton de veille manquant')
  const qs = new URLSearchParams()
  for (const [k, v] of Object.entries(params ?? {})) {
    if (v !== undefined && v !== '') qs.set(k, String(v))
  }
  const url = `${API_BASE}${path}${qs.toString() ? `?${qs}` : ''}`
  const res = await fetch(url, {
    headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    cache: 'no-store',
  })
  if (res.status === 401) throw new Error('Jeton de veille invalide ou expiré')
  if (!res.ok) throw new Error(await readError(res))
  return res.json() as Promise<T>
}

export async function apiDelete(path: string, opts?: { admin?: boolean }): Promise<void> {
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (opts?.admin) {
    const token = getAdminToken()
    if (!token) throw new Error('Session admin manquante')
    headers.Authorization = `Bearer ${token}`
  }
  const res = await fetch(`${API_BASE}${path}`, { method: 'DELETE', headers })
  if (!res.ok && res.status !== 204) throw new Error(await readError(res))
}

export type Province = { code: string; name: string; capital: string; region: string }
export type Theme = { code: string; label: string; sensitivity: 'normal' | 'high' }
export type Meta = {
  provinces: Province[]
  themes: Theme[]
  langs: Array<{ code: string; name: string }>
  sources: Array<{ id: string; name: string; kind: string; lang: string; coverage: string | string[] }>
}

let metaCache: Promise<Meta> | null = null
export function getMeta(): Promise<Meta> {
  if (!metaCache) {
    metaCache = fetch(`${API_BASE}/api/v1/meta`, { headers: { Accept: 'application/json' } }).then(async (r) => {
      if (!r.ok) {
        metaCache = null
        throw new Error(await readError(r))
      }
      return r.json() as Promise<Meta>
    })
  }
  return metaCache
}

export type VeilleArticle = {
  id: number
  title: string
  excerpt: string
  sourceId: string | null
  url: string | null
  image: string | null
  publishedAt: string | null
  collectedAt: string
  lang: string | null
  provinces: string[]
  themes: string[]
  sensitivity: 'normal' | 'high'
  tone?: Tone | null
  toneScore?: number | null
  sourceReliability?: Reliability
}

export type Tone = 'negative' | 'neutral' | 'positive'
export type Reliability = 'trusted' | 'reliable' | 'average' | 'low_trust' | 'unreliable' | 'unrated'

export type Credibility = {
  reliability: Reliability
  reliabilityLabel: string
  bias: string
  biasLabel: string
  transparency: string
  transparencyLabel: string
  note: string | null
  ratedAt: string | null
}

export type CredibilityScales = {
  reliability: Record<string, string>
  bias: Record<string, string>
  transparency: Record<string, string>
}

export type Confidence = {
  level: 'confirme' | 'recoupe' | 'source_unique' | 'a_verifier'
  label: string
  summary: string
  count: number
  strong: number
  weak: number
  sources: Array<{ id: string; name: string; authority: boolean; reliability: Reliability; reliabilityLabel: string }>
}

export type ProvinceStat = {
  code: string
  name: string
  capital: string
  region: string
  total: number
  high: number
  previous: number
  delta: number
  themes: Record<string, number>
  topTheme: string | null
}

/* ---------- Corpus public ---------- */

export type PublicStats = {
  articles: number
  sources: number
  provinces: number
  provincesCoveredThisWeek: number
  langs: number
}

export type Facets = {
  provinces: Array<{ code: string; label: string; count: number }>
  themes: Array<{ code: string; label: string; count: number }>
  langs: Array<{ code: string; label: string; count: number }>
  sources: Array<{ code: string; label: string; count: number }>
  tones?: Array<{ code: string; label: string; count: number }>
}

export type ArticleQuery = {
  province?: string
  theme?: string
  lang?: string
  source?: string
  q?: string
  days?: number
  page?: number
  limit?: number
  sort?: 'date' | 'pertinence'
  tone?: Tone
}

export function qs(params: Record<string, string | number | undefined | null>): string {
  const s = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) {
    if (v !== undefined && v !== null && v !== '' && v !== 0) s.set(k, String(v))
  }
  const out = s.toString()
  return out ? `?${out}` : ''
}

export function getPublicStats(): Promise<PublicStats> {
  return apiGet<PublicStats>('/api/v1/stats')
}

export function getArticles(query: ArticleQuery): Promise<{ total: number; page: number; limit: number; items: VeilleArticle[]; search?: 'hybride' | 'mots-cles' | null }> {
  return apiGet(`/api/v1/articles${qs(query)}`)
}

export function getFacets(days?: number): Promise<Facets> {
  return apiGet<Facets>(`/api/v1/articles/facets${qs({ days })}`)
}

export type AdminSource = {
  id: string
  name: string
  type: string
  url: string
  feedUrl: string | null
  lang: string
  kind: string
  coverage: string | string[]
  enabled: boolean
  articles: number
  articlesThisWeek: number
  lastCollectedAt: string | null
  lastPublishedAt: string | null
  credibility: Credibility
}

export type SourceTest = {
  sourceId: string
  status: 'ok' | 'faible' | 'echec'
  mode: string
  articles: number
  withDate: number
  avgChars: number
  ms: number
  samples: Array<{ title: string; url: string; publishedAt: string | null }>
  error: string | null
}

export type ArticleDetail = {
  article: VeilleArticle & {
    preview: string
    truncated: boolean
    source: null | { id: string; name: string; kind: string; url: string; authority: boolean; credibility: Credibility }
  }
  story: Array<VeilleArticle & { score: number }>
  related: VeilleArticle[]
  corroboration: { sources: Array<{ id: string; name: string }>; count: number; level: 'unique' | 'partiel' | 'large' }
  confidence: Confidence
  /** « Ce que disent les médias » : synthèse rédigée par l'IA, si plusieurs médias rapportent le fait. */
  storySummary?: { text: string; sources: number; lang: string; createdAt: string } | null
}

export type PublicSource = {
  id: string
  name: string
  url: string
  kind: string
  authority: boolean
  lang: string
  coverage: Array<{ code: string; name: string }>
  articles: number
  articles30d: number
  lastPublishedAt: string | null
  credibility: Credibility
}

export function getSources(): Promise<{ items: PublicSource[]; scales: CredibilityScales }> {
  return apiGet('/api/v1/sources')
}

export function rateSource(
  id: string,
  rating: { reliability: string; bias: string; transparency: string; note?: string | null },
): Promise<{ id: string; credibility: Credibility }> {
  return apiPostJson(`/api/v1/admin/sources/${encodeURIComponent(id)}/credibility`, rating, { admin: true, method: 'PUT' })
}

export function getArticle(id: number): Promise<ArticleDetail> {
  return apiGet<ArticleDetail>(`/api/v1/articles/${id}`)
}

/* ---------- Intelligence ---------- */

export type Signal = {
  province: string
  provinceName: string
  theme: string | null
  themeLabel: string | null
  count: number
  expected: number
  ratio: number | null
  score: number
  level: 'nouveau' | 'fort' | 'modere'
  sensitive: boolean
  articles: VeilleArticle[]
}

export type Actor = {
  code: string
  label: string
  type: string
  typeLabel: string
  count: number
  previous: number
  delta: number
  trend: 'hausse' | 'baisse' | 'stable' | 'nouveau'
  query: string
}

export type BlindSpots = {
  days: number
  median: number
  silent: number
  singleSource: number
  provinces: Array<{ code: string; name: string; capital: string; region: string; articles: number; sources: number; status: 'silence' | 'source_unique' | 'faible' | 'couverte' }>
}

export type Rumour = {
  question: string
  count: number
  /** Personnes distinctes (empreinte de conversation, jamais le numéro). */
  people?: number
  botCoverage?: string | null
  firstSeen: string
  lastSeen: string
  channels: Record<string, number>
  keywords: string[]
  corpus: { articles: number; status: 'aucun_article' | 'peu_documente' | 'documente'; items: VeilleArticle[] }
}

export function getSignals(limit = 12): Promise<{ window: number; baselineWindows: number; items: Signal[]; method: string }> {
  return apiGet(`/api/v1/signals${qs({ limit })}`)
}

export function getActors(days = 30, province?: string): Promise<{ days: number; types: Record<string, string>; items: Actor[] }> {
  return apiGet(`/api/v1/actors${qs({ days, province })}`)
}

export function getBlindSpots(days = 30): Promise<BlindSpots> {
  return apiGet(`/api/v1/blind-spots${qs({ days })}`)
}

export function rssUrl(params: { province?: string; theme?: string; lang?: string } = {}): string {
  return `${getApiBase()}/api/v1/rss${qs(params)}`
}

/* ---------- Notes de veille (IA) et rumeurs vérifiées ---------- */

export type NoteArticle = { id: number; title: string; source_id: string; link: string; published_at: string | null }

export type VeilleNote = { scope: string; name: string; text: string; days: number; createdAt: string; articles: NoteArticle[] }

export function getNotesIndex(): Promise<{ items: Array<{ scope: string; name: string; createdAt: string }> }> {
  return apiGet('/api/v1/notes')
}

export function getNote(scope: string): Promise<{ note: VeilleNote | null; name?: string }> {
  return apiGet(`/api/v1/notes/${encodeURIComponent(scope.toLowerCase())}`)
}

export type RumourCoverage = 'aucun_article' | 'peu_documente' | 'documente'

export type PublishedRumour = {
  id: number
  question: string
  note: string | null
  coverage: RumourCoverage
  askedBy: number
  publishedAt: string
  articles: NoteArticle[]
}

export function getPublishedRumours(): Promise<{ items: PublishedRumour[] }> {
  return apiGet('/api/v1/rumours')
}

export function publishRumour(body: { question: string; note?: string; coverage: RumourCoverage; articleIds: number[]; askedBy: number }): Promise<{ id: number }> {
  return apiPostJson('/api/v1/admin/rumours/publish', body, { admin: true })
}

export function unpublishRumour(id: number): Promise<void> {
  return apiDelete(`/api/v1/admin/rumours/published/${id}`, { admin: true })
}
