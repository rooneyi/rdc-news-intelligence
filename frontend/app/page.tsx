"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { ArrowUpRight } from "lucide-react";
import { buttonVariants } from "@/components/ui/button";
import { ThemeToggle } from "@/components/theme-toggle";
import { getAppDisplayName } from "@/lib/app-config";
import { cn } from "@/lib/utils";

const appName = getAppDisplayName();
const year = new Date().getFullYear();

type PublicStats = {
  sources: number | null;
  articles: number | null;
  coverage: number | null;
};

export default function HomePage() {
  const [stats, setStats] = useState<PublicStats | null>(null);

  useEffect(() => {
    fetch("/api/public/stats")
      .then((r) => r.json())
      .then((d) => setStats(d as PublicStats))
      .catch(() => setStats({ sources: null, articles: null, coverage: null }));
  }, []);

  const articlesLabel =
    stats?.articles != null ? stats.articles.toLocaleString("fr-FR") : "—";
  const sourcesLabel = stats?.sources != null ? String(stats.sources) : "—";

  return (
    <main className="relative min-h-screen overflow-hidden bg-background text-foreground">
      <div
        aria-hidden
        className="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_80%_60%_at_15%_0%,color-mix(in_oklch,var(--foreground)_7%,transparent),transparent_55%),radial-gradient(ellipse_70%_50%_at_100%_20%,color-mix(in_oklch,var(--foreground)_5%,transparent),transparent_50%)]"
      />
      <div aria-hidden className="rdc-grain pointer-events-none absolute inset-0 opacity-[0.35] dark:opacity-[0.22]" />

      <div className="relative mx-auto flex min-h-screen w-full max-w-6xl flex-col px-6 py-7 md:px-10 md:py-9">
        <header className="rdc-motion-in mb-10 flex items-center justify-between gap-4 md:mb-14">
          <nav className="flex items-center gap-1 text-sm text-muted-foreground">
            <Link
              href="/client"
              className="px-2.5 py-1.5 transition-colors hover:text-foreground"
            >
              Client
            </Link>
            <Link
              href="/admin"
              className="px-2.5 py-1.5 transition-colors hover:text-foreground"
            >
              Admin
            </Link>
          </nav>
          <ThemeToggle />
        </header>

        <section className="grid flex-1 items-center gap-12 pb-16 lg:grid-cols-[1.15fr_0.85fr] lg:gap-16">
          <div className="rdc-motion-in rdc-motion-delay-1 flex flex-col gap-8">
            <p className="font-heading text-[clamp(2.75rem,8vw,5.5rem)] leading-[0.95] tracking-tight text-foreground">
              {appName}
            </p>

            <div className="flex max-w-xl flex-col gap-4">
              <p className="text-xs tracking-[0.22em] text-muted-foreground uppercase">
                {year} · Fact-checking
              </p>
              <h1 className="text-xl leading-snug text-foreground md:text-2xl md:leading-snug">
                Vérifier une info avant qu&apos;elle ne devienne virale.
              </h1>
              <p className="max-w-md text-[15px] leading-7 text-muted-foreground">
                Corpus local de médias congolais. Verdict clair, sources citées —
                sur le web, WhatsApp et Telegram.
              </p>
            </div>

            <div className="flex flex-wrap items-center gap-3">
              <Link href="/client" className={cn(buttonVariants({ size: "lg" }))}>
                Poser une question
                <ArrowUpRight data-icon="inline-end" />
              </Link>
              <Link
                href="/admin"
                className={cn(buttonVariants({ variant: "outline", size: "lg" }))}
              >
                Administration
              </Link>
            </div>
          </div>

          <aside className="rdc-motion-in rdc-motion-delay-2 relative min-h-[16rem] sm:min-h-[20rem] lg:min-h-[22rem]">
            <div className="absolute inset-0 border border-border bg-muted/20" />
            <div className="absolute inset-0 flex items-center justify-center text-foreground/80">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img
                src="/rdc-mark.svg"
                alt=""
                width={280}
                height={340}
                className="h-auto w-[55%] max-w-[280px] opacity-90 dark:opacity-80"
              />
            </div>
            <div className="absolute inset-x-0 bottom-0 border-t border-border bg-background/80 px-5 py-4 backdrop-blur-sm">
              <p className="font-mono text-[11px] tracking-wide text-muted-foreground uppercase">
                Signal · sources locales
              </p>
              <p className="mt-1 text-sm text-foreground">
                Radio Okapi · ACP · 7sur7 · Actualite.cd
              </p>
            </div>
          </aside>
        </section>

        <section className="rdc-motion-in rdc-motion-delay-3 border-t border-border pt-8">
          <Link
            href="/client"
            className="group flex flex-col gap-4 border border-border px-5 py-5 transition-colors hover:border-foreground/30 md:flex-row md:items-end md:justify-between md:px-6 md:py-6"
          >
            <div className="flex max-w-xl flex-col gap-2">
              <p className="text-xs tracking-[0.2em] text-muted-foreground uppercase">
                Projet
              </p>
              <h2 className="font-heading text-2xl tracking-tight md:text-3xl">
                Fact-checking RDC
              </h2>
              <p className="text-sm leading-6 text-muted-foreground">
                Vérification structurée sur un corpus local de médias fiables.
              </p>
            </div>
            <span className="inline-flex items-center gap-1 text-sm text-foreground">
              Voir
              <ArrowUpRight className="size-4 transition-transform duration-300 group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
            </span>
          </Link>

          <div className="mt-6 flex flex-wrap gap-x-8 gap-y-2 border-t border-border pt-5 text-xs text-muted-foreground">
            <span>
              Sources{" "}
              <span className="tabular-nums text-foreground">
                {stats == null ? "…" : sourcesLabel}
              </span>
            </span>
            <span>
              Articles{" "}
              <span className="tabular-nums text-foreground">
                {stats == null ? "…" : articlesLabel}
              </span>
            </span>
            <span>
              Vectorisés{" "}
              <span className="tabular-nums text-foreground">
                {stats?.coverage != null
                  ? `${stats.coverage}%`
                  : stats == null
                    ? "…"
                    : "—"}
              </span>
            </span>
          </div>
        </section>

        <footer className="mt-auto flex items-center justify-between pt-10 text-xs text-muted-foreground">
          <span>{appName}</span>
          <span>{year}</span>
        </footer>
      </div>
    </main>
  );
}
