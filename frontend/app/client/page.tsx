"use client";

import { useEffect, useRef, useState, type KeyboardEvent } from "react";
import {
  AlertCircle,
  Bot,
  ChevronDown,
  ChevronUp,
  Clock,
  Loader2,
  Menu,
  MessageSquarePlus,
  RotateCcw,
  Send,
  Settings,
  User,
} from "lucide-react";
import { AppShell } from "@/components/app-shell";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Textarea } from "@/components/ui/textarea";
import { cn } from "@/lib/utils";

type ChatMessage = {
  id: number;
  role: "assistant" | "user";
  content: string;
  meta?: string;
};

const WELCOME: ChatMessage = {
  id: 1,
  role: "assistant",
  content:
    "Bienvenue. Pose ta question sur l'actualité RDC et je réponds avec un verdict et des sources locales.",
  meta: "Canal web",
};

const STORAGE_KEY_MESSAGES = "rdc-chat-messages";
const STORAGE_KEY_RECENT = "rdc-chat-recent";
const MAX_RECENT = 5;

const STREAM_IDLE_MS = (() => {
  const raw = process.env.NEXT_PUBLIC_RAG_STREAM_IDLE_MS;
  const n = raw ? Number.parseInt(raw, 10) : NaN;
  if (Number.isFinite(n) && n >= 60_000) return Math.min(n, 3_600_000);
  return 1_200_000;
})();

function parseNdjsonLines(
  buf: string,
  onEvent: (ev: {
    type: string;
    sources?: unknown[];
    text?: string;
    message?: string;
  }) => void,
) {
  const lines = buf.split("\n");
  const rest = lines.pop() ?? "";
  for (const line of lines) {
    if (!line.trim()) continue;
    try {
      onEvent(
        JSON.parse(line) as {
          type: string;
          sources?: unknown[];
          text?: string;
          message?: string;
        },
      );
    } catch {
      /* ligne partielle */
    }
  }
  return rest;
}

function loadStoredMessages(): ChatMessage[] {
  try {
    const raw = localStorage.getItem(STORAGE_KEY_MESSAGES);
    if (!raw) return [WELCOME];
    const parsed = JSON.parse(raw) as ChatMessage[];
    return Array.isArray(parsed) && parsed.length > 0 ? parsed : [WELCOME];
  } catch {
    return [WELCOME];
  }
}

function loadRecentQueries(): string[] {
  try {
    const raw = localStorage.getItem(STORAGE_KEY_RECENT);
    if (!raw) return [];
    const parsed = JSON.parse(raw) as string[];
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

function addRecentQuery(query: string) {
  try {
    const prev = loadRecentQueries();
    const deduped = [query, ...prev.filter((q) => q !== query)].slice(
      0,
      MAX_RECENT,
    );
    localStorage.setItem(STORAGE_KEY_RECENT, JSON.stringify(deduped));
  } catch {
    /* ignore */
  }
}

export default function ClientPage() {
  const [query, setQuery] = useState("");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [messages, setMessages] = useState<ChatMessage[]>([WELCOME]);
  const [sideOpen, setSideOpen] = useState(true);
  const [recentOpen, setRecentOpen] = useState(true);
  const [settingsOpen, setSettingsOpen] = useState(false);
  const [recentQueries, setRecentQueries] = useState<string[]>([]);
  const [hasSavedSession, setHasSavedSession] = useState(false);
  const bottomRef = useRef<HTMLDivElement | null>(null);
  const hydrated = useRef(false);

  /* Hydratation localStorage côté client uniquement */
  useEffect(() => {
    if (hydrated.current) return;
    hydrated.current = true;
    const stored = loadStoredMessages();
    setMessages(stored);
    setRecentQueries(loadRecentQueries());
    setHasSavedSession(stored.length > 1);
  }, []);

  /* Auto-save messages dès qu'ils changent */
  useEffect(() => {
    if (!hydrated.current) return;
    try {
      localStorage.setItem(STORAGE_KEY_MESSAGES, JSON.stringify(messages));
      setHasSavedSession(messages.length > 1);
    } catch {
      /* ignore */
    }
  }, [messages]);

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: "smooth" });
  }, [messages, loading]);

  const handleKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === "Enter" && !e.shiftKey) {
      e.preventDefault();
      void handleSubmit();
    }
  };

  const startNewChat = () => {
    setMessages([WELCOME]);
    setError(null);
    try {
      localStorage.removeItem(STORAGE_KEY_MESSAGES);
    } catch {
      /* ignore */
    }
    setHasSavedSession(false);
  };

  const restoreSession = () => {
    const stored = loadStoredMessages();
    setMessages(stored);
    setHasSavedSession(stored.length > 1);
  };

  const useRecentQuery = (q: string) => {
    setQuery(q);
  };

  const handleSubmit = async () => {
    const trimmed = query.trim();
    if (!trimmed || loading) return;
    setError(null);
    setLoading(true);

    addRecentQuery(trimmed);
    setRecentQueries(loadRecentQueries());

    const userMsg: ChatMessage = {
      id: Date.now(),
      role: "user",
      content: trimmed,
      meta: "Toi",
    };
    const asstId = Date.now() + 1;
    const assistantPlaceholder: ChatMessage = {
      id: asstId,
      role: "assistant",
      content: "",
      meta: "Génération…",
    };
    setMessages((prev) => [...prev, userMsg, assistantPlaceholder]);
    setQuery("");

    const controller = new AbortController();
    let idleAbortId: number | undefined;
    const resetIdleAbort = () => {
      if (idleAbortId !== undefined) window.clearTimeout(idleAbortId);
      idleAbortId = window.setTimeout(
        () => controller.abort(),
        STREAM_IDLE_MS,
      );
    };

    try {
      const res = await fetch("/api/fastapi/rag/stream", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ query: trimmed }),
        signal: controller.signal,
      });

      if (!res.ok) {
        const p = await res.json().catch(() => ({}));
        throw new Error(p?.error ?? "Erreur serveur.");
      }

      const reader = res.body?.getReader();
      if (!reader) throw new Error("Aucun flux de réponse.");
      const decoder = new TextDecoder();
      let buf = "",
        summary = "",
        srcCount = 0;

      const update = (content: string, meta: string) =>
        setMessages((prev) =>
          prev.map((m) => (m.id === asstId ? { ...m, content, meta } : m)),
        );

      const handleEvent = (ev: {
        type: string;
        sources?: unknown[];
        text?: string;
        message?: string;
      }) => {
        resetIdleAbort();
        if (ev.type === "sources") {
          srcCount = Array.isArray(ev.sources) ? ev.sources.length : 0;
          update(
            summary ||
              "Sources trouvées. Génération de la réponse (Ollama peut prendre 1–3 min sur CPU)…",
            `${srcCount} source(s)`,
          );
        } else if (ev.type === "summary_chunk") {
          summary += ev.text ?? "";
          update(summary, `${srcCount} source(s)`);
        } else if (ev.type === "error") {
          const msg = ev.message ?? "Erreur IA.";
          setError(msg);
          update(msg, "Erreur");
        } else if (ev.type === "done") {
          update(summary || "Aucune réponse générée.", `${srcCount} source(s)`);
        }
      };

      resetIdleAbort();
      while (true) {
        const { done, value } = await reader.read();
        if (done) break;
        if (value?.byteLength) resetIdleAbort();
        buf += decoder.decode(value, { stream: true });
        buf = parseNdjsonLines(buf, handleEvent);
      }
      buf = parseNdjsonLines(buf + "\n", handleEvent);
    } catch (err) {
      const message =
        err instanceof Error && err.name === "AbortError"
          ? `Aucune donnée reçue depuis ${Math.round(STREAM_IDLE_MS / 60_000)} min (flux interrompu ou bloqué). Vérifie Ollama (port 11434), FastAPI, et augmente NEXT_PUBLIC_RAG_STREAM_IDLE_MS si besoin.`
          : err instanceof Error
            ? err.message
            : "Impossible de joindre le service IA.";
      setError(message);
    } finally {
      if (idleAbortId !== undefined) window.clearTimeout(idleAbortId);
      setLoading(false);
    }
  };

  return (
    <AppShell
      brand={process.env.NEXT_PUBLIC_APP_NAME?.trim() || "RDC News Intelligence"}
      subtitle="Espace client"
      links={[{ href: "/", label: "Accueil" }]}
      maxWidthClass="max-w-7xl"
      actions={
        <Button
          type="button"
          variant="outline"
          size="icon-sm"
          className="md:hidden"
          onClick={() => setSideOpen((v) => !v)}
          aria-label="Afficher la sidebar"
        >
          <Menu />
        </Button>
      }
    >
      <div className="grid flex-1 gap-4 md:grid-cols-[220px_1fr]">
        {sideOpen ? (
          <aside className="flex flex-col gap-4 border border-border p-4">
            <div className="space-y-2">
              <Button
                type="button"
                variant="outline"
                className="w-full justify-start"
                onClick={startNewChat}
              >
                <MessageSquarePlus /> Nouveau chat
              </Button>
              <Button
                type="button"
                variant="outline"
                className="w-full justify-start"
                onClick={restoreSession}
                disabled={!hasSavedSession}
              >
                <RotateCcw /> Reprendre
              </Button>
            </div>

            <div className="border-t border-border pt-3">
              <button
                type="button"
                onClick={() => setRecentOpen((v) => !v)}
                className="mb-2 flex w-full items-center justify-between text-xs uppercase tracking-wider text-muted-foreground"
              >
                <span className="flex items-center gap-1.5">
                  <Clock size={11} /> Récentes
                </span>
                {recentOpen ? <ChevronUp size={12} /> : <ChevronDown size={12} />}
              </button>
              {recentOpen ? (
                <ul className="space-y-1">
                  {recentQueries.length === 0 ? (
                    <li className="text-xs text-muted-foreground">Aucune question encore.</li>
                  ) : (
                    recentQueries.map((q, i) => (
                      <li key={i}>
                        <button
                          type="button"
                          onClick={() => useRecentQuery(q)}
                          className="w-full truncate px-2 py-1.5 text-left text-xs text-muted-foreground transition hover:bg-muted hover:text-foreground"
                          title={q}
                        >
                          {q}
                        </button>
                      </li>
                    ))
                  )}
                </ul>
              ) : null}
            </div>

            <div className="mt-auto border-t border-border pt-3">
              <button
                type="button"
                onClick={() => setSettingsOpen((v) => !v)}
                className="flex w-full items-center gap-2 text-xs text-muted-foreground transition hover:text-foreground"
              >
                <Settings size={12} />
                Paramètres
                {settingsOpen ? (
                  <ChevronUp size={11} className="ml-auto" />
                ) : (
                  <ChevronDown size={11} className="ml-auto" />
                )}
              </button>
              {settingsOpen ? (
                <div className="mt-2 border border-border bg-muted/30 p-3 text-[11px] text-muted-foreground">
                  <p className="mb-1 font-medium text-foreground">Stream idle timeout</p>
                  <p className="font-mono">{Math.round(STREAM_IDLE_MS / 60_000)} min</p>
                  <p className="mt-2 leading-4">
                    Via{" "}
                    <span className="font-mono">NEXT_PUBLIC_RAG_STREAM_IDLE_MS</span>
                  </p>
                </div>
              ) : null}
            </div>
          </aside>
        ) : null}

        <section className="flex min-h-[70vh] flex-col border border-border">
          <div className="border-b border-border px-4 py-3">
            <p className="text-xs uppercase tracking-wider text-muted-foreground">
              Conversation
            </p>
          </div>

          <div className="flex-1 space-y-4 overflow-y-auto px-4 py-4">
            {messages.map((msg) => (
              <div
                key={msg.id}
                className={msg.role === "user" ? "flex justify-end" : "flex"}
              >
                {msg.role === "assistant" ? (
                  <div className="mr-2 mt-1 border border-border bg-muted p-2 text-foreground">
                    <Bot size={13} />
                  </div>
                ) : null}
                <div
                  className={cn(
                    "max-w-[82%] px-4 py-3 text-sm",
                    msg.role === "user"
                      ? "bg-primary text-primary-foreground"
                      : "border border-border bg-muted/40 text-foreground",
                  )}
                >
                  <p className="whitespace-pre-wrap leading-6">{msg.content}</p>
                  {msg.meta ? (
                    <p
                      className={cn(
                        "mt-2 text-xs",
                        msg.role === "user"
                          ? "text-primary-foreground/70"
                          : "text-muted-foreground",
                      )}
                    >
                      {msg.meta}
                    </p>
                  ) : null}
                </div>
                {msg.role === "user" ? (
                  <div className="ml-2 mt-1 border border-border bg-muted p-2 text-foreground">
                    <User size={13} />
                  </div>
                ) : null}
              </div>
            ))}
            {loading ? (
              <div className="flex items-center gap-2 text-sm text-muted-foreground">
                <Loader2 size={14} className="animate-spin" /> Génération…
              </div>
            ) : null}
            <div ref={bottomRef} />
          </div>

          {error ? (
            <div className="mx-4 mb-2">
              <Alert variant="destructive">
                <AlertCircle />
                <AlertDescription>{error}</AlertDescription>
              </Alert>
            </div>
          ) : null}

          <div className="border-t border-border p-4">
            <div className="flex items-end gap-2 border border-border p-2">
              <Textarea
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                onKeyDown={handleKey}
                rows={1}
                placeholder="Pose ta question (Entrée pour envoyer)"
                className="max-h-32 min-h-9 flex-1 resize-none border-0 bg-transparent shadow-none focus-visible:ring-0"
              />
              <Button
                type="button"
                size="icon"
                onClick={() => void handleSubmit()}
                disabled={!query.trim() || loading}
                aria-label="Envoyer"
              >
                <Send />
              </Button>
            </div>
          </div>
        </section>
      </div>
    </AppShell>
  );
}
