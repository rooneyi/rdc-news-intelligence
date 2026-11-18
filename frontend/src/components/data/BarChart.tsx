import { useId, useState } from 'react'

type Datum = { label: string; value: number; hint?: string }

/**
 * Histogramme vertical à une série (une seule teinte, la magnitude), avec info-bulle au survol
 * et tableau équivalent pour les lecteurs d’écran. Barres fines, bout arrondi de 4 px côté valeur,
 * 2 px d’écart entre barres, grille discrète.
 */
export function BarChart({ data, height = 180, unit = 'articles', caption }: { data: Datum[]; height?: number; unit?: string; caption: string }) {
  const [hover, setHover] = useState<number | null>(null)
  const id = useId()
  const max = Math.max(1, ...data.map((d) => d.value))
  const ticks = niceTicks(max)
  const top = ticks[ticks.length - 1]
  const w = 100 / Math.max(1, data.length)
  const h = hover !== null ? data[hover] : null

  return (
    <figure className="m-0">
      <div className="relative" style={{ height }}>
        {/* Grille et graduations */}
        {ticks.map((t) => (
          <div key={t} className="absolute inset-x-0 flex items-center gap-2" style={{ bottom: `${(t / top) * 100}%` }} aria-hidden>
            <span className="w-7 -translate-y-1/2 text-right text-[11px] tabular-nums text-[var(--ink-soft)]">{t}</span>
            <span className="h-px flex-1 -translate-y-1/2 bg-[var(--line)]" />
          </div>
        ))}
        <div className="absolute inset-y-0 left-9 right-0 flex items-end" onMouseLeave={() => setHover(null)} aria-hidden>
          {data.map((d, i) => (
            <div
              key={d.label}
              className="flex h-full items-end px-px"
              style={{ width: `${w}%` }}
              onMouseEnter={() => setHover(i)}
            >
              <div
                className={`w-full rounded-t-[4px] transition-opacity ${hover === null || hover === i ? 'opacity-100' : 'opacity-40'}`}
                style={{ height: `${(d.value / top) * 100}%`, minHeight: d.value > 0 ? 2 : 0, background: 'var(--primary)' }}
              />
            </div>
          ))}
        </div>
        {h ? (
          <div
            role="status"
            className="pointer-events-none absolute -top-2 z-10 -translate-x-1/2 -translate-y-full whitespace-nowrap rounded-md border border-[var(--line)] bg-[var(--popover)] px-2.5 py-1.5 text-xs shadow-md"
            style={{ left: `calc(2.25rem + (100% - 2.25rem) * ${(hover! + 0.5) / data.length})` }}
          >
            <p className="text-[var(--ink-soft)]">{h.hint ?? h.label}</p>
            <p className="font-medium tabular-nums">{h.value.toLocaleString('fr-FR')} {unit}</p>
          </div>
        ) : null}
      </div>
      <div className="ml-9 mt-2 flex justify-between text-[11px] text-[var(--ink-soft)]" aria-hidden>
        <span>{data[0]?.label}</span>
        <span>{data[data.length - 1]?.label}</span>
      </div>
      <figcaption className="sr-only" id={id}>{caption}</figcaption>
      <table className="sr-only" aria-describedby={id}>
        <thead><tr><th>Jour</th><th>{unit}</th></tr></thead>
        <tbody>{data.map((d) => <tr key={d.label}><td>{d.hint ?? d.label}</td><td>{d.value}</td></tr>)}</tbody>
      </table>
    </figure>
  )
}

/** Graduations « rondes » (0, 2, 4… ; 0, 5, 10… ; 0, 10, 20…) couvrant le maximum. */
export function niceTicks(max: number, count = 4): number[] {
  const raw = Math.max(1, max) / count
  const pow = 10 ** Math.floor(Math.log10(raw))
  // Des comptes d'articles : jamais de pas inférieur à 1.
  const step = Math.max(1, [1, 2, 5, 10].map((m) => m * pow).find((s) => s >= raw) ?? pow * 10)
  const out = [0]
  while (out[out.length - 1] < max) out.push(out[out.length - 1] + step)
  return out
}
