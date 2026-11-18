/**
 * Bibliothèque personnelle stockée dans ce navigateur : articles enregistrés (rangés par dossier)
 * et historique de lecture. Rien n'est envoyé au serveur.
 */
import { useSyncExternalStore } from 'react'
import type { VeilleArticle } from './api'

export type SavedItem = {
  id: number
  title: string
  sourceId: string | null
  publishedAt: string | null
  provinces: string[]
  folder: string
  savedAt: string
}
export type HistoryItem = { id: number; title: string; sourceId: string | null; viewedAt: string }

const SAVED = 'rdc_saved_v1'
const HISTORY = 'rdc_history_v1'
export const DEFAULT_FOLDER = 'Mes articles'

const listeners = new Set<() => void>()
let cache: { saved: SavedItem[]; history: HistoryItem[] } | null = null
const EMPTY = { saved: [] as SavedItem[], history: [] as HistoryItem[] }

function read<T>(key: string): T[] {
  try {
    const raw = localStorage.getItem(key)
    return raw ? (JSON.parse(raw) as T[]) : []
  } catch {
    return []
  }
}

function snapshot() {
  if (typeof window === 'undefined') return EMPTY
  if (!cache) cache = { saved: read<SavedItem>(SAVED), history: read<HistoryItem>(HISTORY) }
  return cache
}

function write(next: { saved: SavedItem[]; history: HistoryItem[] }) {
  cache = next
  try {
    localStorage.setItem(SAVED, JSON.stringify(next.saved))
    localStorage.setItem(HISTORY, JSON.stringify(next.history))
  } catch {
    /* stockage plein ou désactivé : la bibliothèque reste en mémoire pour cette visite */
  }
  listeners.forEach((l) => l())
}

function subscribe(l: () => void) {
  listeners.add(l)
  const onStorage = (e: StorageEvent) => {
    if (e.key === SAVED || e.key === HISTORY) {
      cache = null
      l()
    }
  }
  window.addEventListener('storage', onStorage)
  return () => {
    listeners.delete(l)
    window.removeEventListener('storage', onStorage)
  }
}

export function useLibrary() {
  return useSyncExternalStore(subscribe, snapshot, () => EMPTY)
}

export function isSaved(id: number): boolean {
  return snapshot().saved.some((s) => s.id === id)
}

export function toggleSaved(a: Pick<VeilleArticle, 'id' | 'title' | 'sourceId' | 'publishedAt' | 'provinces'>, folder = DEFAULT_FOLDER) {
  const s = snapshot()
  if (s.saved.some((x) => x.id === a.id)) {
    write({ ...s, saved: s.saved.filter((x) => x.id !== a.id) })
  } else {
    const item: SavedItem = {
      id: a.id,
      title: a.title,
      sourceId: a.sourceId,
      publishedAt: a.publishedAt,
      provinces: a.provinces,
      folder,
      savedAt: new Date().toISOString(),
    }
    write({ ...s, saved: [item, ...s.saved].slice(0, 500) })
  }
}

export function moveToFolder(id: number, folder: string) {
  const s = snapshot()
  const name = folder.trim() || DEFAULT_FOLDER
  write({ ...s, saved: s.saved.map((x) => (x.id === id ? { ...x, folder: name } : x)) })
}

export function recordView(a: Pick<VeilleArticle, 'id' | 'title' | 'sourceId'>) {
  const s = snapshot()
  const item: HistoryItem = { id: a.id, title: a.title, sourceId: a.sourceId, viewedAt: new Date().toISOString() }
  write({ ...s, history: [item, ...s.history.filter((h) => h.id !== a.id)].slice(0, 100) })
}

export function clearHistory() {
  write({ ...snapshot(), history: [] })
}

export function folders(saved: SavedItem[]): string[] {
  return Array.from(new Set([DEFAULT_FOLDER, ...saved.map((s) => s.folder)]))
}
