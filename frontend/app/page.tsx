"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { ArrowUpRight } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { Separator } from "@/components/ui/separator";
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
    <main className="mx-auto flex min-h-screen w-full max-w-3xl flex-col px-6 py-8 md:px-8 md:py-10">
      <header className="rdc-motion-in mb-16 flex items-center justify-between gap-4">
        <p className="font-heading text-xl tracking-tight text-foreground md:text-2xl">
          {appName}
        </p>
        <div className="flex items-center gap-2">
          <Link href="/client" className={cn(buttonVariants({ variant: "ghost", size: "sm" }))}>
            Client
          </Link>
          <Link href="/admin" className={cn(buttonVariants({ variant: "ghost", size: "sm" }))}>
            Admin
          </Link>
          <ThemeToggle />
        </div>
      </header>

      <section className="rdc-motion-in rdc-motion-delay-1 flex flex-1 flex-col justify-center gap-10 pb-16">
        <div className="flex flex-col gap-5">
          <Badge variant="outline" className="w-fit font-normal text-muted-foreground">
            WhatsApp · Telegram · Web
          </Badge>
          <h1 className="max-w-2xl font-heading text-4xl leading-[1.1] tracking-tight text-foreground md:text-5xl">
            Vérifier une info avant qu&apos;elle ne devienne virale.
          </h1>
          <p className="max-w-lg text-base leading-7 text-muted-foreground md:text-[17px]">
            Plateforme de fact-checking pour la RDC. Corpus local de médias fiables,
            verdict clair, sources citées.
          </p>
          <div className="flex flex-wrap items-center gap-3 pt-1">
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

        <Separator />

        <article className="rdc-motion-in rdc-motion-delay-2 group flex flex-col gap-3">
          <p className="text-xs tracking-[0.2em] text-muted-foreground uppercase">{year}</p>
          <Link
            href="/client"
            className="flex items-start justify-between gap-6 transition-opacity hover:opacity-70"
          >
            <div className="flex flex-col gap-2">
              <h2 className="font-heading text-2xl tracking-tight text-foreground md:text-3xl">
                Fact-checking RDC
              </h2>
              <p className="max-w-md text-sm leading-6 text-muted-foreground">
                Vérification structurée sur un corpus local — Radio Okapi, ACP, 7sur7 et
                d&apos;autres sources congolaises.
              </p>
            </div>
            <span className="mt-1 inline-flex items-center gap-1 text-sm text-foreground">
              Voir
              <ArrowUpRight className="size-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
            </span>
          </Link>
          <div className="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-xs text-muted-foreground">
            <span>
              Sources{" "}
              <span className="text-foreground tabular-nums">
                {stats == null ? "…" : sourcesLabel}
              </span>
            </span>
            <span>
              Articles{" "}
              <span className="text-foreground tabular-nums">
                {stats == null ? "…" : articlesLabel}
              </span>
            </span>
            <span>
              Vectorisés{" "}
              <span className="text-foreground tabular-nums">
                {stats?.coverage != null ? `${stats.coverage}%` : stats == null ? "…" : "—"}
              </span>
            </span>
          </div>
        </article>
      </section>

      <footer className="rdc-motion-in rdc-motion-delay-3 flex items-center justify-between border-t border-border pt-6 text-xs text-muted-foreground">
        <span>{appName}</span>
        <span>{year}</span>
      </footer>
    </main>
  );
}
