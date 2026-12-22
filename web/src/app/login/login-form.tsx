"use client";

import { useRouter } from "next/navigation";

import { AccountForm, TextField } from "@/components/account-form";
import { useSession } from "@/components/session-provider";

export function LoginForm() {
  const { login } = useSession();
  const router = useRouter();

  return (
    <AccountForm
      submitLabel="Se connecter"
      onSubmit={async (value) => {
        await login(value("username"), value("password"));
        router.push("/");
      }}
    >
      <TextField name="username" label="Nom d'utilisateur" autoComplete="username" required />
      <TextField
        name="password"
        label="Mot de passe"
        type="password"
        autoComplete="current-password"
        required
      />
    </AccountForm>
  );
}
