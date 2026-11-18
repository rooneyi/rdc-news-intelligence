import { describe, expect, it } from 'vitest'
import { CONFIDENCE, negativeShare, RELIABILITY, reliabilityBadge } from './trust'

describe('reliabilityBadge', () => {
  it('ne montre rien pour un média non évalué ou moyen', () => {
    expect(reliabilityBadge(undefined)).toBeNull()
    expect(reliabilityBadge('unrated')).toBeNull()
    expect(reliabilityBadge('average')).toBeNull()
  })

  it('signale les médias fiables et peu fiables', () => {
    expect(reliabilityBadge('trusted')?.label).toBe('Très fiable')
    expect(reliabilityBadge('unreliable')?.label).toBe('Non fiable')
  })

  it('a un libellé pour chaque niveau', () => {
    for (const value of Object.values(RELIABILITY)) expect(value.label).not.toBe('')
    for (const value of Object.values(CONFIDENCE)) expect(value.short).not.toBe('')
  })
})

describe('negativeShare', () => {
  it('refuse de conclure sur un petit échantillon', () => {
    expect(negativeShare({ negative: 3, neutral: 2 })).toBeNull()
  })

  it('arrondit la part des articles négatifs', () => {
    expect(negativeShare({ negative: 7, neutral: 12, positive: 1 })).toBe(35)
  })
})
