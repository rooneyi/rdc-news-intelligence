import { StatusBar } from 'expo-status-bar'
import { useState } from 'react'
import {
  ActivityIndicator,
  Linking,
  Pressable,
  SafeAreaView,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native'
import { streamCheck, type StreamEvent } from './src/api'

type Source = NonNullable<StreamEvent['sources']>[number]

export default function App() {
  const [query, setQuery] = useState('')
  const [answer, setAnswer] = useState('')
  const [sources, setSources] = useState<Source[]>([])
  const [error, setError] = useState<string | null>(null)
  const [loading, setLoading] = useState(false)

  async function onAsk() {
    if (!query.trim() || loading) return
    setLoading(true)
    setError(null)
    setAnswer('')
    setSources([])
    try {
      await streamCheck(query.trim(), (event) => {
        if (event.type === 'token' && event.text) {
          setAnswer((prev) => prev + event.text)
        } else if (event.type === 'sources' && event.sources) {
          setSources(event.sources)
        } else if (event.type === 'final') {
          if (event.summary) setAnswer(event.summary)
          if (event.sources) setSources(event.sources)
        } else if (event.type === 'error') {
          setError(event.message || 'Erreur de génération')
        }
      })
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Erreur réseau')
    } finally {
      setLoading(false)
    }
  }

  return (
    <SafeAreaView style={styles.safe}>
      <StatusBar style="dark" />
      <ScrollView contentContainerStyle={styles.container}>
        <Text style={styles.brand}>RDC News Intelligence</Text>
        <Text style={styles.subtitle}>
          Recherche documentaire sourcée — le mobile parle uniquement à l’API Symfony.
        </Text>

        <TextInput
          style={styles.input}
          multiline
          placeholder="Votre question sur l’actualité en RDC…"
          placeholderTextColor="#6b8588"
          value={query}
          onChangeText={setQuery}
          editable={!loading}
        />

        <Pressable
          style={[styles.button, (loading || !query.trim()) && styles.buttonDisabled]}
          onPress={onAsk}
          disabled={loading || !query.trim()}
        >
          {loading ? (
            <ActivityIndicator color="#fff" />
          ) : (
            <Text style={styles.buttonText}>Chercher</Text>
          )}
        </Pressable>

        {error ? <Text style={styles.error}>{error}</Text> : null}

        {answer ? (
          <View style={styles.card}>
            <Text style={styles.cardTitle}>Éléments trouvés</Text>
            <Text style={styles.answer}>{answer}</Text>
          </View>
        ) : null}

        {sources.length > 0 ? (
          <View style={styles.card}>
            <Text style={styles.cardTitle}>Sources</Text>
            {sources.map((s, i) => (
              <Pressable
                key={`${s.url ?? s.title}-${i}`}
                onPress={() => s.url && Linking.openURL(s.url)}
                style={styles.source}
              >
                <Text style={styles.sourceTitle}>{s.title || s.url || `Source ${i + 1}`}</Text>
                {s.published_at ? <Text style={styles.meta}>{s.published_at}</Text> : null}
                {s.excerpt ? <Text style={styles.meta}>{s.excerpt}</Text> : null}
              </Pressable>
            ))}
          </View>
        ) : null}
      </ScrollView>
    </SafeAreaView>
  )
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#e7f3ec' },
  container: { padding: 20, gap: 14 },
  brand: {
    fontSize: 28,
    fontWeight: '800',
    color: '#173a40',
    marginTop: 12,
  },
  subtitle: { color: '#416166', fontSize: 15, lineHeight: 22 },
  input: {
    minHeight: 120,
    borderWidth: 1,
    borderColor: 'rgba(23,58,64,0.14)',
    borderRadius: 12,
    padding: 14,
    backgroundColor: 'rgba(255,255,255,0.85)',
    color: '#173a40',
    textAlignVertical: 'top',
  },
  button: {
    backgroundColor: '#2f6a4a',
    borderRadius: 10,
    paddingVertical: 14,
    alignItems: 'center',
  },
  buttonDisabled: { opacity: 0.5 },
  buttonText: { color: '#fff', fontWeight: '700', fontSize: 16 },
  error: { color: '#b42318', backgroundColor: '#fef3f2', padding: 10, borderRadius: 8 },
  card: {
    backgroundColor: 'rgba(255,255,255,0.8)',
    borderRadius: 12,
    padding: 14,
    borderWidth: 1,
    borderColor: 'rgba(23,58,64,0.14)',
    gap: 8,
  },
  cardTitle: { fontSize: 18, fontWeight: '700', color: '#173a40' },
  answer: { color: '#173a40', lineHeight: 22 },
  source: { paddingVertical: 8, borderTopWidth: 1, borderTopColor: 'rgba(23,58,64,0.08)' },
  sourceTitle: { color: '#328f97', fontWeight: '700' },
  meta: { color: '#416166', marginTop: 4, fontSize: 13 },
})
