import { useEffect, useState } from 'react'

type Mode = 'system' | 'light' | 'dark'
const KEY = 'rdc_theme'

export function applyTheme(mode: Mode) {
  const dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches)
  document.documentElement.classList.toggle('dark', dark)
}

/** Script inline exécuté avant l'affichage : évite le flash blanc en mode sombre. */
export const THEME_BOOT = `try{var m=localStorage.getItem('${KEY}')||'system';if(m==='dark'||(m==='system'&&matchMedia('(prefers-color-scheme: dark)').matches))document.documentElement.classList.add('dark')}catch(e){}`

export function ThemeSwitcher() {
  const [mode, setMode] = useState<Mode>('system')
  useEffect(() => {
    try {
      setMode((localStorage.getItem(KEY) as Mode) || 'system')
    } catch {
      /* stockage indisponible */
    }
    const mq = window.matchMedia('(prefers-color-scheme: dark)')
    const onChange = () => {
      let m: Mode = 'system'
      try {
        m = (localStorage.getItem(KEY) as Mode) || 'system'
      } catch {
        /* rien */
      }
      if (m === 'system') applyTheme('system')
    }
    mq.addEventListener('change', onChange)
    return () => mq.removeEventListener('change', onChange)
  }, [])

  function choose(m: Mode) {
    setMode(m)
    try {
      localStorage.setItem(KEY, m)
    } catch {
      /* rien */
    }
    applyTheme(m)
  }

  const opts: Array<{ m: Mode; label: string; d: string }> = [
    { m: 'system', label: 'Thème du système', d: 'M4 5h16v11H4zM9 20h6M12 16v4' },
    { m: 'light', label: 'Thème clair', d: 'M12 4V2m0 20v-2m8-8h2M2 12h2m13.7-5.7 1.4-1.4M4.9 19.1l1.4-1.4m0-11.4L4.9 4.9m14.2 14.2-1.4-1.4M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z' },
    { m: 'dark', label: 'Thème sombre', d: 'M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z' },
  ]
  return (
    <div role="group" aria-label="Choisir le thème" className="flex rounded-full border border-[var(--line)] p-0.5">
      {opts.map((o) => (
        <button
          key={o.m}
          type="button"
          aria-label={o.label}
          aria-pressed={mode === o.m}
          title={o.label}
          onClick={() => choose(o.m)}
          className={`rounded-full p-1.5 ${mode === o.m ? 'bg-[var(--paper-deep)] text-[var(--ink)]' : 'text-[var(--ink-soft)] hover:text-[var(--ink)]'}`}
        >
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
            <path d={o.d} />
          </svg>
        </button>
      ))}
    </div>
  )
}
