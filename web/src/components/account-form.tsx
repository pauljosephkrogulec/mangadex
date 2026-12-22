"use client";

import { Field } from "@base-ui/react/field";
import { Form } from "@base-ui/react/form";
import { useState, type ComponentProps, type ReactNode } from "react";

import { Button } from "@/components/ui/button";
import { ApiError, errorMessage } from "@/lib/api";

/** Mise en page commune des écrans de compte. */
export function AccountPage({ title, children }: { title: string; children: ReactNode }) {
  return (
    <main className="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center gap-6 p-8">
      <h1 className="text-2xl font-bold tracking-tight">{title}</h1>
      {children}
    </main>
  );
}

/**
 * Formulaire qui affiche les erreurs de l'API : sous chaque champ concerné, sinon au-dessus du bouton.
 */
export function AccountForm({
  submitLabel,
  onSubmit,
  children,
}: {
  submitLabel: string;
  /** @param value donne la saisie d'un champ à partir de son nom */
  onSubmit: (value: (name: string) => string) => Promise<void>;
  children: ReactNode;
}) {
  const [error, setError] = useState<unknown>();
  const [pending, setPending] = useState(false);

  const fieldErrors = error instanceof ApiError ? error.fieldErrors : {};
  const hasFieldErrors = Object.keys(fieldErrors).length > 0;

  const handleSubmit = async (values: Record<string, string>) => {
    setPending(true);
    setError(undefined);
    try {
      await onSubmit((name) => values[name] ?? "");
    } catch (cause) {
      setError(cause);
    } finally {
      setPending(false);
    }
  };

  return (
    <Form<Record<string, string>>
      // Avant l'hydratation, un envoi natif en GET mettrait le mot de passe dans l'URL.
      method="post"
      className="flex flex-col gap-4"
      errors={fieldErrors}
      onFormSubmit={(values) => void handleSubmit(values)}
    >
      {children}
      {error !== undefined && !hasFieldErrors && (
        <p role="alert" className="text-sm text-destructive">
          {errorMessage(error)}
        </p>
      )}
      <Button type="submit" size="lg" disabled={pending} focusableWhenDisabled>
        {submitLabel}
      </Button>
    </Form>
  );
}

export function TextField({
  name,
  label,
  description,
  ...props
}: { name: string; label: string; description?: string } & Omit<
  ComponentProps<typeof Field.Control>,
  "name" | "className"
>) {
  return (
    <Field.Root name={name} className="flex flex-col gap-1.5">
      <Field.Label className="text-sm font-medium">{label}</Field.Label>
      <Field.Control
        className="h-9 rounded-lg border border-input bg-transparent px-2.5 text-base outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm"
        {...props}
      />
      {description && (
        <Field.Description className="text-sm text-muted-foreground">
          {description}
        </Field.Description>
      )}
      <Field.Error className="text-sm text-destructive" />
    </Field.Root>
  );
}
