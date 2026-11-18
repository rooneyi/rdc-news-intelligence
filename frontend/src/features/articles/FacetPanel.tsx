import { useState, type ReactNode } from 'react'

export type FacetOption = { code: string; label: string; count?: number }

/** Groupe de filtres repliable, avec compteurs, à la manière d’un moteur documentaire. */
export function FacetGroup({
  title,
  options,
  selected,
  onSelect,
  defaultOpen = true,
  allLabel,
  maxVisible = 8,
  hideEmpty = false,
}: {
  title: string
  options: FacetOption[]
  selected: string | null
  onSelect: (code: string | null) => void
  defaultOpen?: boolean
  allLabel?: string
  maxVisible?: number
  hideEmpty?: boolean
}) {
  const [open, setOpen] = useState(defaultOpen)
  const [expanded, setExpanded] = useState(false)
  const list = hideEmpty ? options.filter((o) => (o.count ?? 0) > 0 || o.code === selected) : options
  const visible = expanded ? list : list.slice(0, maxVisible)
  return (
    <div className="border-b border-[var(--line)] py-3 last:border-b-0">
      <button
        type="button"
        className="flex w-full items-center gap-2 px-1 text-left text-sm font-semibold"
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
      >
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden className={`transition-transform ${open ? '' : '-rotate-90'}`}>
          <path d="m6 9 6 6 6-6" />
        </svg>
        {title}
      </button>
      {open ? (
        <ul className="mt-2 flex flex-col">
          {allLabel ? (
            <FacetRow active={selected === null} onClick={() => onSelect(null)}>
              {allLabel}
            </FacetRow>
          ) : null}
          {visible.map((o) => (
            <FacetRow key={o.code} active={selected === o.code} onClick={() => onSelect(selected === o.code ? null : o.code)} count={o.count}>
              {o.label}
            </FacetRow>
          ))}
          {list.length > maxVisible ? (
            <li>
              <button type="button" className="mt-1 px-2 text-xs text-[var(--brand)] hover:underline" onClick={() => setExpanded((v) => !v)}>
                {expanded ? 'Voir moins' : `Voir tout (${list.length})`}
              </button>
            </li>
          ) : null}
        </ul>
      ) : null}
    </div>
  )
}

function FacetRow({ children, active, onClick, count }: { children: ReactNode; active: boolean; onClick: () => void; count?: number }) {
  return (
    <li>
      <button
        type="button"
        onClick={onClick}
        aria-pressed={active}
        className={`flex w-full items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors ${
          active ? 'bg-[var(--paper-deep)] font-medium text-[var(--ink)]' : 'text-[var(--ink-soft)] hover:text-[var(--ink)]'
        }`}
      >
        <span className="leading-5">{children}</span>
        {count !== undefined ? <span className="text-xs tabular-nums text-[var(--ink-soft)]">{count}</span> : null}
      </button>
    </li>
  )
}
