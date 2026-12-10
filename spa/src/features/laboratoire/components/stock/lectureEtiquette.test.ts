import { describe, expect, it } from 'vitest'
import { identifiantDepuisLecture } from './lectureEtiquette'

describe('identifiantDepuisLecture', () => {
  it('lit l’adresse encodée dans le QR code', () => {
    expect(identifiantDepuisLecture('https://epotracer.onrender.com/etiquette/EPO-26-7FK2QA')).toBe('EPO-26-7FK2QA')
    expect(identifiantDepuisLecture('http://localhost:5173/etiquette/EPO%2026')).toBe('EPO 26')
    expect(identifiantDepuisLecture('https://x.bf/inventaire?etiquette=EPO-1')).toBe('EPO-1')
  })

  it('garde l’identifiant brut (Code 128, douchette, saisie)', () => {
    expect(identifiantDepuisLecture('  EPO-26-7FK2QA \n')).toBe('EPO-26-7FK2QA')
    expect(identifiantDepuisLecture('')).toBe('')
  })
})
