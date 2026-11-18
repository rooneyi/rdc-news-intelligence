import { beforeEach, describe, expect, it, vi } from 'vitest'

// La bibliothèque vit dans le navigateur : on simule window et localStorage.
function installStorage(initial: Record<string, string> = {}) {
  const data = new Map(Object.entries(initial))
  const storage = {
    getItem: (k: string) => data.get(k) ?? null,
    setItem: (k: string, v: string) => void data.set(k, v),
    removeItem: (k: string) => void data.delete(k),
  }
  vi.stubGlobal('window', { addEventListener: () => {}, removeEventListener: () => {} })
  vi.stubGlobal('localStorage', storage)
  return data
}

const article = (id: number) => ({ id, title: `Article ${id}`, sourceId: 'radiookapi', publishedAt: null, provinces: ['NK'] })

async function load() {
  vi.resetModules()
  return import('./library')
}

describe('bibliothèque', () => {
  beforeEach(() => vi.unstubAllGlobals())

  it('enregistre puis retire un article', async () => {
    const data = installStorage()
    const lib = await load()

    lib.toggleSaved(article(1))
    expect(lib.isSaved(1)).toBe(true)
    expect(JSON.parse(data.get('rdc_saved_v1')!)[0].folder).toBe(lib.DEFAULT_FOLDER)

    lib.toggleSaved(article(1))
    expect(lib.isSaved(1)).toBe(false)
  })

  it('range dans un dossier et liste les dossiers', async () => {
    installStorage()
    const lib = await load()

    lib.toggleSaved(article(1))
    lib.toggleSaved(article(2))
    lib.moveToFolder(2, '  Sud-Kivu  ')
    lib.moveToFolder(1, '   ')

    const saved = JSON.parse(localStorage.getItem('rdc_saved_v1')!)
    expect(lib.folders(saved)).toEqual(['Mes articles', 'Sud-Kivu'])
  })

  it('garde un historique sans doublon, le plus récent en premier', async () => {
    installStorage()
    const lib = await load()

    lib.recordView(article(1))
    lib.recordView(article(2))
    lib.recordView(article(1))

    const history = JSON.parse(localStorage.getItem('rdc_history_v1')!)
    expect(history.map((h: { id: number }) => h.id)).toEqual([1, 2])

    lib.clearHistory()
    expect(JSON.parse(localStorage.getItem('rdc_history_v1')!)).toEqual([])
  })

  it('ignore un stockage corrompu', async () => {
    installStorage({ rdc_saved_v1: '{pas du json' })
    const lib = await load()

    expect(lib.isSaved(1)).toBe(false)
  })
})
