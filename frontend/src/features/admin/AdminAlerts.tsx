import { useEffect, useState } from 'react'
import { Button } from '#/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '#/components/ui/card'
import { Input } from '#/components/ui/input'
import { apiDelete, apiGet, apiPostJson, getMeta, type Meta } from '#/lib/api'

type Rule = {
  id: number
  name: string
  description: string
  channel: 'whatsapp' | 'telegram' | 'webhook'
  target: string
  highOnly: boolean
  active: boolean
  lastTriggeredAt: string | null
}
type AlertRow = { id: number; ruleName: string | null; title: string | null; url: string | null; status: string; createdAt: string }

export function AdminAlerts() {
  const [meta, setMeta] = useState<Meta | null>(null)
  const [rules, setRules] = useState<Rule[]>([])
  const [alerts, setAlerts] = useState<AlertRow[]>([])
  const [error, setError] = useState<string | null>(null)
  const [form, setForm] = useState({ name: '', provinces: [] as string[], themes: [] as string[], keywords: '', channel: 'webhook', target: '', highOnly: false })

  function reload() {
    apiGet<{ items: Rule[] }>('/api/v1/admin/watch-rules', { admin: true }).then((r) => setRules(r.items)).catch((e) => setError(String(e.message ?? e)))
    apiGet<{ items: AlertRow[] }>('/api/v1/admin/alerts', { admin: true }).then((r) => setAlerts(r.items)).catch(() => undefined)
  }
  useEffect(() => {
    getMeta().then(setMeta).catch(() => undefined)
    reload()
  }, [])

  async function create(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    try {
      await apiPostJson('/api/v1/admin/watch-rules', { ...form, keywords: form.keywords.split(',').map((k) => k.trim()).filter(Boolean) }, { admin: true })
      setForm({ ...form, name: '', keywords: '', target: '' })
      reload()
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Erreur')
    }
  }

  const toggle = (list: string[], v: string) => (list.includes(v) ? list.filter((x) => x !== v) : [...list, v])

  return (
    <div className="flex flex-col gap-6">
      <Card>
        <CardHeader>
          <CardTitle>Nouvelle alerte</CardTitle>
          <CardDescription>
            Un article déclenche l’alerte s’il correspond à tous les critères remplis. Les abonnés WhatsApp peuvent aussi
            s’inscrire eux-mêmes (« SUIVRE Goma sécurité »).
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={create} className="flex flex-col gap-3 text-sm">
            <Input placeholder="Nom (ex. ONG X — Ituri sécurité)" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            <fieldset className="flex flex-wrap gap-1">
              <legend className="mb-1 font-semibold">Provinces</legend>
              {(meta?.provinces ?? []).map((p) => (
                <button type="button" key={p.code} onClick={() => setForm({ ...form, provinces: toggle(form.provinces, p.code) })} aria-pressed={form.provinces.includes(p.code)} className={`rounded-full border px-2 py-0.5 text-xs ${form.provinces.includes(p.code) ? 'border-[var(--forest)] bg-[var(--forest)] text-[var(--on-brand)]' : 'border-[var(--line)]'}`}>
                  {p.name}
                </button>
              ))}
            </fieldset>
            <fieldset className="flex flex-wrap gap-1">
              <legend className="mb-1 font-semibold">Thèmes</legend>
              {(meta?.themes ?? []).map((t) => (
                <button type="button" key={t.code} onClick={() => setForm({ ...form, themes: toggle(form.themes, t.code) })} aria-pressed={form.themes.includes(t.code)} className={`rounded-full border px-2 py-0.5 text-xs ${form.themes.includes(t.code) ? 'border-[var(--forest)] bg-[var(--forest)] text-[var(--on-brand)]' : 'border-[var(--line)]'}`}>
                  {t.label}
                </button>
              ))}
            </fieldset>
            <Input placeholder="Mots-clés séparés par des virgules (optionnel)" value={form.keywords} onChange={(e) => setForm({ ...form, keywords: e.target.value })} />
            <div className="flex flex-wrap gap-2">
              <select className="h-10 rounded-md border border-[var(--line)] bg-[var(--surface)] px-2" value={form.channel} onChange={(e) => setForm({ ...form, channel: e.target.value })}>
                <option value="webhook">Webhook (Slack, Teams, n8n…)</option>
                <option value="whatsapp">WhatsApp</option>
                <option value="telegram">Telegram</option>
              </select>
              <Input className="flex-1" placeholder={form.channel === 'webhook' ? 'https://…' : form.channel === 'telegram' ? 'Identifiant du chat Telegram (ex. -1001234567890)' : '243XXXXXXXXX@s.whatsapp.net'} value={form.target} onChange={(e) => setForm({ ...form, target: e.target.value })} />
            </div>
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={form.highOnly} onChange={(e) => setForm({ ...form, highOnly: e.target.checked })} />
              Seulement les sujets sensibles (santé, sécurité, humanitaire)
            </label>
            {error ? <p className="text-red-700">{error}</p> : null}
            <Button type="submit">Créer l’alerte</Button>
          </form>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Alertes actives ({rules.filter((r) => r.active).length})</CardTitle>
        </CardHeader>
        <CardContent>
          <ul className="flex flex-col divide-y divide-[var(--line)] text-sm">
            {rules.map((r) => (
              <li key={r.id} className="flex items-center justify-between gap-3 py-2">
                <div>
                  <p className="font-semibold">{r.name} {r.active ? '' : <span className="text-[var(--ink-soft)]">(arrêtée)</span>}</p>
                  <p className="text-[var(--ink-soft)]">{r.description} · {r.channel} {r.target}{r.highOnly ? ' · sensibles seulement' : ''}</p>
                </div>
                <Button type="button" variant="outline" onClick={() => apiDelete(`/api/v1/admin/watch-rules/${r.id}`, { admin: true }).then(reload)}>Supprimer</Button>
              </li>
            ))}
            {rules.length === 0 ? <li className="py-2 text-[var(--ink-soft)]">Aucune règle.</li> : null}
          </ul>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Dernières alertes envoyées</CardTitle>
        </CardHeader>
        <CardContent>
          <ul className="flex flex-col gap-1 text-sm">
            {alerts.map((a) => (
              <li key={a.id} className="flex justify-between gap-3 border-b border-[var(--line)] py-1">
                <span className="truncate">{a.ruleName} → {a.url ? <a className="text-[var(--river-mid)] hover:underline" href={a.url} target="_blank" rel="noreferrer">{a.title}</a> : a.title}</span>
                <span className="shrink-0 text-[var(--ink-soft)]">{a.status} · {new Date(a.createdAt).toLocaleString('fr-CD')}</span>
              </li>
            ))}
            {alerts.length === 0 ? <li className="text-[var(--ink-soft)]">Aucune alerte pour l’instant.</li> : null}
          </ul>
        </CardContent>
      </Card>
    </div>
  )
}
