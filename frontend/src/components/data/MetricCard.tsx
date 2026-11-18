import type { ReactNode } from 'react'

type MetricCardProps = {
  label: string
  value: number | string
  suffix?: string
  detail?: string
  icon?: ReactNode
  tone?: 'neutral' | 'healthy' | 'warning'
}

const TONE = {
  neutral: 'text-[var(--ink-soft)]',
  healthy: 'text-[var(--ok-ink)]',
  warning: 'text-[var(--warn-ink)]',
}

/** Indicateur clé (reprise de la MetricCard de Basango) : libellé, grand nombre, détail. */
export function MetricCard({ label, value, suffix, detail, icon, tone = 'neutral' }: MetricCardProps) {
  return (
    <div className="flex flex-col gap-2 rounded-xl border border-[var(--line)] bg-[var(--card)] p-4">
      <p className="text-sm text-[var(--ink-soft)]">{label}</p>
      <p className="text-4xl font-semibold tabular-nums tracking-tight">
        {typeof value === 'number' ? value.toLocaleString('fr-FR') : value}
        {suffix ? <span className="text-2xl">{suffix}</span> : null}
      </p>
      {detail ? (
        <p className="flex items-center gap-2 text-sm">
          {icon ? <span className={TONE[tone]}>{icon}</span> : null}
          <span className="text-[var(--ink-soft)]">{detail}</span>
        </p>
      ) : null}
    </div>
  )
}
