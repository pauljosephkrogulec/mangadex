import type { Metadata } from "next";
import Link from "next/link";

import { AccountPage } from "@/components/account-form";

import { LoginForm } from "./login-form";

export const metadata: Metadata = { title: "Se connecter — Mangadex" };

export default function LoginPage() {
  return (
    <AccountPage title="Se connecter">
      <LoginForm />
      <p className="text-sm text-muted-foreground">
        Pas encore de compte ?{" "}
        <Link href="/register" className="text-foreground underline underline-offset-4">
          Créer un compte
        </Link>
      </p>
    </AccountPage>
  );
}
