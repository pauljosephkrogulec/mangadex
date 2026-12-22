"use client";

import Link from "next/link";
import { useState } from "react";

import { AccountForm, TextField } from "@/components/account-form";
import { register } from "@/lib/api";

// Mêmes bornes que App\Entity\User : l'API reste seule juge, ceci évite un aller-retour.
export function RegisterForm() {
  const [sentTo, setSentTo] = useState<string>();

  if (sentTo !== undefined) {
    return (
      <p role="status">
        Un lien de confirmation a été envoyé à <strong>{sentTo}</strong>. Ouvre-le dans les 24
        heures pour pouvoir te connecter.
      </p>
    );
  }

  return (
    <>
      <AccountForm
        submitLabel="Créer mon compte"
        onSubmit={async (value) => {
          const email = value("email");
          await register({
            username: value("username"),
            email,
            plainPassword: value("plainPassword"),
          });
          setSentTo(email);
        }}
      >
        <TextField
          name="username"
          label="Nom d'utilisateur"
          description="De 3 à 30 lettres sans accent, chiffres ou _."
          autoComplete="username"
          minLength={3}
          maxLength={30}
          pattern="[A-Za-z0-9_]+"
          required
        />
        <TextField name="email" label="Email" type="email" autoComplete="email" required />
        <TextField
          name="plainPassword"
          label="Mot de passe"
          description="8 caractères minimum."
          type="password"
          autoComplete="new-password"
          minLength={8}
          required
        />
      </AccountForm>
      <p className="text-sm text-muted-foreground">
        Déjà un compte ?{" "}
        <Link href="/login" className="text-foreground underline underline-offset-4">
          Se connecter
        </Link>
      </p>
    </>
  );
}
