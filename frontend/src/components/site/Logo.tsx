/**
 * Emblème original : carré bleu ciel traversé d’une bande rouge liserée de jaune, avec une étoile,
 * clin d’œil aux couleurs nationales sans reprendre le drapeau à l’identique.
 */
export function LogoMark({ size = 28 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <defs>
        <clipPath id="rdc-logo-clip">
          <rect x="1" y="1" width="30" height="30" rx="7" />
        </clipPath>
      </defs>
      <g clipPath="url(#rdc-logo-clip)">
        <rect x="1" y="1" width="30" height="30" fill="#0b6bdb" />
        <path d="M1 25 L25 1 H31 V5 L5 31 H1 Z" fill="#f7d618" />
        <path d="M1 28 L28 1 H31 V2 L2 31 H1 Z" fill="#ce1021" />
      </g>
      <path d="M9 5.2l1.15 2.35 2.6.38-1.88 1.83.44 2.58L9 11.12l-2.32 1.22.44-2.58-1.88-1.83 2.6-.38z" fill="#f7d618" />
    </svg>
  )
}

export function Logo() {
  return (
    <span className="flex items-center gap-2.5">
      <LogoMark />
      <span className="text-[17px] font-semibold tracking-tight text-[var(--ink)]">RDC News Intelligence</span>
    </span>
  )
}
