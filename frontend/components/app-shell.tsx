"use client";

import Link from "next/link";
import { ThemeToggle } from "@/components/theme-toggle";
import { buttonVariants } from "@/components/ui/button";
import { Separator } from "@/components/ui/separator";
import { cn } from "@/lib/utils";

type NavLink = {
  href: string;
  label: string;
};

type Props = {
  brand: string;
  subtitle?: string;
  links?: NavLink[];
  actions?: React.ReactNode;
  children: React.ReactNode;
  className?: string;
  maxWidthClass?: string;
};

export function AppShell({
  brand,
  subtitle,
  links = [],
  actions,
  children,
  className,
  maxWidthClass = "max-w-6xl",
}: Props) {
  return (
    <div className="relative min-h-screen bg-background">
      <div
        aria-hidden
        className="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_70%_45%_at_0%_0%,color-mix(in_oklch,var(--foreground)_5%,transparent),transparent_55%)]"
      />
      <div
        className={cn(
          "relative mx-auto flex min-h-screen w-full flex-col px-5 py-6 md:px-8",
          maxWidthClass,
          className,
        )}
      >
        <header className="mb-6 flex flex-wrap items-center justify-between gap-3">
          <div className="flex min-w-0 flex-col gap-0.5">
            <Link
              href="/"
              className="font-heading text-xl tracking-tight text-foreground md:text-2xl"
            >
              {brand}
            </Link>
            {subtitle ? (
              <p className="text-xs text-muted-foreground">{subtitle}</p>
            ) : null}
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {links.map((l) => (
              <Link
                key={l.href}
                href={l.href}
                className={cn(buttonVariants({ variant: "ghost", size: "sm" }))}
              >
                {l.label}
              </Link>
            ))}
            {actions}
            <ThemeToggle />
          </div>
        </header>
        <Separator className="mb-8" />
        {children}
      </div>
    </div>
  );
}
