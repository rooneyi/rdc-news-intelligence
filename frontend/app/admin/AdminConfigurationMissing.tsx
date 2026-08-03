import Link from "next/link";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { buttonVariants } from "@/components/ui/button";
import { cn } from "@/lib/utils";

export default function AdminConfigurationMissing() {
  return (
    <main className="mx-auto flex min-h-screen max-w-lg flex-col justify-center px-6 py-16">
      <Alert variant="destructive">
        <AlertTitle>Configuration admin manquante</AlertTitle>
        <AlertDescription>
          Définissez <code className="font-mono">ADMIN_PASSWORD</code>,{" "}
          <code className="font-mono">ADMIN_SESSION_SECRET</code> et{" "}
          <code className="font-mono">ADMIN_EMAIL</code> dans les variables
          d&apos;environnement du frontend. Pour le titre affiché, ajoutez aussi{" "}
          <code className="font-mono">NEXT_PUBLIC_APP_NAME</code>, puis redémarrez
          Next.js.
        </AlertDescription>
      </Alert>
      <p className="mt-6 text-center">
        <Link href="/" className={cn(buttonVariants({ variant: "outline", size: "sm" }))}>
          Accueil
        </Link>
      </p>
    </main>
  );
}
