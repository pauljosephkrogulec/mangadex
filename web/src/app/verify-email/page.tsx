import type { Metadata } from "next";
import { Suspense } from "react";

import { AccountPage } from "@/components/account-form";

import { VerifyEmail } from "./verify-email";

export const metadata: Metadata = {
  title: "Confirmation de l'email — Mangadex",
  // Le lien signé est dans l'URL : il ne doit pas fuiter vers un autre site.
  referrer: "no-referrer",
};

export default function VerifyEmailPage() {
  return (
    <AccountPage title="Confirmation de ton email">
      <Suspense fallback={<p role="status">Vérification en cours…</p>}>
        <VerifyEmail />
      </Suspense>
    </AccountPage>
  );
}
