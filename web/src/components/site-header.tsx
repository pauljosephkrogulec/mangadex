"use client";

import Link from "next/link";
import { useState } from "react";

import { useSession } from "@/components/session-provider";
import { Button, buttonVariants } from "@/components/ui/button";
import { errorMessage } from "@/lib/api";

export function SiteHeader() {
  return (
    <header className="flex h-14 items-center justify-between border-b px-4">
      <Link href="/" className="font-semibold">
        Mangadex
      </Link>
      <nav aria-label="Compte" className="flex items-center gap-2">
        <AccountMenu />
      </nav>
    </header>
  );
}

function AccountMenu() {
  const { user, logout } = useSession();
  const [error, setError] = useState<string>();
  const [pending, setPending] = useState(false);

  // Rien plutôt qu'un « Se connecter » qui clignoterait pour un utilisateur connecté.
  if (user === undefined) {
    return null;
  }

  if (user === null) {
    return (
      <>
        <Link href="/login" className={buttonVariants({ variant: "ghost" })}>
          Se connecter
        </Link>
        <Link href="/register" className={buttonVariants()}>
          Créer un compte
        </Link>
      </>
    );
  }

  const handleLogout = async () => {
    setPending(true);
    setError(undefined);
    try {
      await logout();
    } catch (cause) {
      setError(errorMessage(cause));
    } finally {
      setPending(false);
    }
  };

  return (
    <>
      {error && (
        <p role="alert" className="text-sm text-destructive">
          {error}
        </p>
      )}
      <span className="text-sm text-muted-foreground">{user.username}</span>
      <Button variant="outline" disabled={pending} onClick={handleLogout}>
        Se déconnecter
      </Button>
    </>
  );
}
