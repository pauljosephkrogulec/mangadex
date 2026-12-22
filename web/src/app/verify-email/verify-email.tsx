"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";

import { buttonVariants } from "@/components/ui/button";
import { errorMessage, verifyEmail } from "@/lib/api";

export function VerifyEmail() {
  const query = useSearchParams().toString();
  const [result, setResult] = useState<{ error?: string }>();

  useEffect(() => {
    let ignored = false;
    // Sans risque si l'effet s'exécute deux fois (mode strict) : l'opération est idempotente.
    verifyEmail(query).then(
      () => {
        if (!ignored) setResult({});
      },
      (cause: unknown) => {
        if (!ignored) setResult({ error: errorMessage(cause) });
      },
    );

    return () => {
      ignored = true;
    };
  }, [query]);

  if (!result) {
    return <p role="status">Vérification en cours…</p>;
  }

  if (result.error) {
    return (
      <p role="alert" className="text-destructive">
        {result.error}
      </p>
    );
  }

  return (
    <>
      <p role="status">Ton adresse email est confirmée. Tu peux maintenant te connecter.</p>
      <Link href="/login" className={buttonVariants({ size: "lg" })}>
        Se connecter
      </Link>
    </>
  );
}
