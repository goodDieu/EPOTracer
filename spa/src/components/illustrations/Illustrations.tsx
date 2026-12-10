/**
 * Illustrations des pages d'état, dessinées en SVG avec les couleurs de la marque (variables CSS : clair et sombre).
 * Elles sont décoratives (aria-hidden) : le message de la page porte le sens.
 */
const fond = 'var(--color-forest-soft)'
const trait = 'var(--color-forest)'
const doux = 'var(--color-border)'
const accent = 'var(--color-warning)'

function Cadre({ children }: { children: React.ReactNode }) {
  return (
    <svg viewBox="0 0 240 180" className="h-auto w-[min(260px,70vw)]" aria-hidden focusable="false">
      <ellipse cx="120" cy="160" rx="86" ry="10" fill={doux} opacity="0.6" />
      <circle cx="120" cy="86" r="70" fill={fond} />
      {children}
    </svg>
  )
}

export function IllustrationIntrouvable() {
  return (
    <Cadre>
      <path d="M62 120 L96 104 L132 120 L170 104 L170 52 L132 68 L96 52 L62 68 Z" fill="var(--color-surface)" stroke={trait} strokeWidth="3" strokeLinejoin="round" />
      <path d="M96 52 L96 104 M132 68 L132 120" stroke={trait} strokeWidth="2" opacity="0.5" />
      <path d="M78 86 q14 -14 26 -2 t24 4 t26 -8" fill="none" stroke={accent} strokeWidth="3" strokeDasharray="5 6" strokeLinecap="round" />
      <circle cx="160" cy="62" r="16" fill="var(--color-surface)" stroke={trait} strokeWidth="3" />
      <text x="160" y="69" textAnchor="middle" fontSize="20" fontWeight="800" fill={trait}>
        ?
      </text>
    </Cadre>
  )
}

export function IllustrationInterdit() {
  return (
    <Cadre>
      <path d="M120 30 L162 46 V84 C162 112 144 130 120 140 C96 130 78 112 78 84 V46 Z" fill="var(--color-surface)" stroke={trait} strokeWidth="3" strokeLinejoin="round" />
      <rect x="102" y="80" width="36" height="30" rx="5" fill={trait} />
      <path d="M108 80 V70 a12 12 0 0 1 24 0 V80" fill="none" stroke={trait} strokeWidth="4" />
      <circle cx="120" cy="93" r="4" fill="var(--color-surface)" />
      <rect x="118.5" y="94" width="3" height="9" rx="1.5" fill="var(--color-surface)" />
    </Cadre>
  )
}

export function IllustrationErreurServeur() {
  return (
    <Cadre>
      <rect x="70" y="48" width="100" height="72" rx="10" fill="var(--color-surface)" stroke={trait} strokeWidth="3" />
      <path d="M70 66 H170" stroke={trait} strokeWidth="3" />
      <circle cx="82" cy="57" r="3" fill={accent} />
      <circle cx="92" cy="57" r="3" fill={doux} />
      <path d="M100 84 l12 12 m0 -12 l-12 12 M128 84 l12 12 m0 -12 l-12 12" stroke={trait} strokeWidth="3" strokeLinecap="round" />
      <path d="M104 110 q16 -8 32 0" fill="none" stroke={trait} strokeWidth="3" strokeLinecap="round" />
      <path d="M176 40 l-8 14 h10 l-8 14" fill="none" stroke={accent} strokeWidth="3" strokeLinejoin="round" />
    </Cadre>
  )
}

export function IllustrationSessionExpiree() {
  return (
    <Cadre>
      <path d="M96 40 H144 M96 132 H144" stroke={trait} strokeWidth="4" strokeLinecap="round" />
      <path d="M100 40 C100 70 140 74 140 86 C140 98 100 102 100 132 M140 40 C140 70 100 74 100 86 C100 98 140 102 140 132" fill="var(--color-surface)" stroke={trait} strokeWidth="3" />
      <path d="M108 120 C112 108 128 108 132 120 Z" fill={accent} />
      <path d="M114 64 L126 64 L120 74 Z" fill={accent} />
    </Cadre>
  )
}

export function IllustrationHorsLigne() {
  return (
    <Cadre>
      <path d="M78 82 a60 60 0 0 1 84 0 M92 96 a40 40 0 0 1 56 0 M106 110 a20 20 0 0 1 28 0" fill="none" stroke={trait} strokeWidth="4" strokeLinecap="round" />
      <circle cx="120" cy="124" r="5" fill={trait} />
      <path d="M80 50 L160 130" stroke={accent} strokeWidth="5" strokeLinecap="round" />
    </Cadre>
  )
}

export function IllustrationMaintenance() {
  return (
    <Cadre>
      <circle cx="120" cy="86" r="30" fill="var(--color-surface)" stroke={trait} strokeWidth="3" />
      <circle cx="120" cy="86" r="10" fill={fond} stroke={trait} strokeWidth="3" />
      {[0, 45, 90, 135, 180, 225, 270, 315].map((a) => (
        <rect key={a} x="116" y="48" width="8" height="12" rx="2" fill={trait} transform={`rotate(${a} 120 86)`} />
      ))}
      <path d="M150 120 l22 22" stroke={accent} strokeWidth="6" strokeLinecap="round" />
      <circle cx="146" cy="116" r="9" fill="none" stroke={accent} strokeWidth="4" />
    </Cadre>
  )
}
