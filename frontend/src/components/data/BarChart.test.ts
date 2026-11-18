import { describe, expect, it } from 'vitest'
import { niceTicks } from './BarChart'

describe('niceTicks', () => {
  it('couvre le maximum avec des pas ronds', () => {
    expect(niceTicks(5)).toEqual([0, 2, 4, 6])
    expect(niceTicks(37)).toEqual([0, 10, 20, 30, 40])
    expect(niceTicks(1)).toEqual([0, 1])
  })
})
