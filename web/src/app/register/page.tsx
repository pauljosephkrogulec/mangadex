import type { Metadata } from "next";

import { AccountPage } from "@/components/account-form";

import { RegisterForm } from "./register-form";

export const metadata: Metadata = { title: "Créer un compte — Mangadex" };

export default function RegisterPage() {
  return (
    <AccountPage title="Créer un compte">
      <RegisterForm />
    </AccountPage>
  );
}
