import type { Confidence, Reliability, Tone } from './api'

/**
 * Libellés et tons visuels des notions de confiance. Les couleurs ne portent qu'une information
 * secondaire : chaque état a toujours un libellé lisible.
 */

export const RELIABILITY: Record<Reliability, { label: string; tone: string }> = {
  trusted: { label: 'Très fiable', tone: 'bg-[var(--ok-bg)] text-[var(--ok-ink)]' },
  reliable: { label: 'Fiable', tone: 'bg-[var(--ok-bg)] text-[var(--ok-ink)]' },
  average: { label: 'Fiabilité moyenne', tone: 'bg-[var(--paper-deep)] text-[var(--ink)]' },
  low_trust: { label: 'Fiabilité faible', tone: 'bg-[var(--warn-bg)] text-[var(--warn-ink)]' },
  unreliable: { label: 'Non fiable', tone: 'bg-[var(--warn-bg)] text-[var(--warn-ink)]' },
  unrated: { label: 'Non évaluée', tone: 'bg-[var(--paper-deep)] text-[var(--ink-soft)]' },
}

export const CONFIDENCE: Record<Confidence['level'], { short: string; tone: string }> = {
  confirme: { short: 'Confirmé', tone: 'bg-[var(--ok-bg)] text-[var(--ok-ink)]' },
  recoupe: { short: 'Recoupé', tone: 'bg-[var(--paper-deep)] text-[var(--ink)]' },
  source_unique: { short: 'Source unique', tone: 'bg-[var(--paper-deep)] text-[var(--ink-soft)]' },
  a_verifier: { short: 'À vérifier', tone: 'bg-[var(--warn-bg)] text-[var(--warn-ink)]' },
}

export const TONE: Record<Tone, { label: string; dot: string }> = {
  negative: { label: 'Ton négatif', dot: 'bg-[var(--warn-ink)]' },
  neutral: { label: 'Ton neutre', dot: 'bg-[var(--ink-soft)]' },
  positive: { label: 'Ton positif', dot: 'bg-[var(--ok-ink)]' },
}

/** Une note n'est montrée sur une carte que si elle apporte une information (média évalué). */
export function reliabilityBadge(r: Reliability | undefined): { label: string; tone: string } | null {
  if (!r || r === 'unrated' || r === 'average') return null
  return RELIABILITY[r]
}

/** Part d'articles négatifs, arrondie, ou null quand l'échantillon est trop petit pour dire quoi que ce soit. */
export function negativeShare(counts: Partial<Record<Tone, number>>, minSample = 10): number | null {
  const total = (counts.negative ?? 0) + (counts.neutral ?? 0) + (counts.positive ?? 0)
  if (total < minSample) return null
  return Math.round(((counts.negative ?? 0) / total) * 100)
}
