const API_BASE = (process.env.EXPO_PUBLIC_API_BASE_URL || 'http://127.0.0.1:8080').replace(
  /\/$/,
  '',
)

export type StreamEvent = {
  type: string
  text?: string
  summary?: string
  message?: string
  sources?: Array<{ title?: string; url?: string; excerpt?: string; published_at?: string }>
}

export async function streamCheck(
  query: string,
  onEvent: (event: StreamEvent) => void,
): Promise<void> {
  const res = await fetch(`${API_BASE}/api/v1/checks/stream`, {
    method: 'POST',
    headers: {
      Accept: 'application/x-ndjson',
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({ query, channel: 'mobile', top_k: 5 }),
  })

  if (!res.ok || !res.body) {
    const data = await res.json().catch(() => ({}))
    throw new Error((data as { error?: string }).error || `Erreur ${res.status}`)
  }

  const reader = res.body.getReader()
  const decoder = new TextDecoder()
  let buffer = ''

  while (true) {
    const { done, value } = await reader.read()
    if (done) break
    buffer += decoder.decode(value, { stream: true })
    const lines = buffer.split('\n')
    buffer = lines.pop() || ''
    for (const line of lines) {
      const trimmed = line.trim()
      if (!trimmed) continue
      try {
        onEvent(JSON.parse(trimmed) as StreamEvent)
      } catch {
        // ignore
      }
    }
  }
}
