import { describe, expect, it } from 'vitest'
import { qs } from './api'

describe('qs', () => {
  it('ignore les valeurs vides et zéro', () => {
    expect(qs({ province: 'NK', theme: '', days: 0, page: undefined, lang: null })).toBe('?province=NK')
  })

  it('encode les recherches', () => {
    expect(qs({ q: '"riposte Ebola" -Kinshasa' })).toBe('?q=%22riposte+Ebola%22+-Kinshasa')
  })

  it('renvoie une chaîne vide sans paramètre', () => {
    expect(qs({})).toBe('')
  })
})
