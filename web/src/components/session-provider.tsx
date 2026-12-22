"use client";

import { createContext, use, useEffect, useState, type ReactNode } from "react";

import * as api from "@/lib/api";

interface Session {
  /** `undefined` tant que l'API n'a pas répondu, `null` pour un visiteur. */
  user: api.CurrentUser | null | undefined;
  login: (username: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
}

const SessionContext = createContext<Session | null>(null);

/**
 * Qui est connecté. Demandé à l'API depuis le navigateur : le JWT est dans un cookie httpOnly, et les
 * pages restent ainsi statiques.
 */
export function SessionProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<Session["user"]>();

  useEffect(() => {
    let ignored = false;
    const update = (current: api.CurrentUser | null) => {
      // Une connexion a pu aboutir avant cette réponse : elle l'emporte.
      if (!ignored) setUser((previous) => (previous === undefined ? current : previous));
    };
    api.fetchCurrentUser().then(update, () => {
      // API injoignable : le site reste utilisable en visiteur.
      update(null);
    });

    return () => {
      ignored = true;
    };
  }, []);

  const session: Session = {
    user,
    login: async (username, password) => {
      await api.login(username, password);
      setUser(await api.fetchCurrentUser());
    },
    logout: async () => {
      await api.logout();
      setUser(null);
    },
  };

  return <SessionContext value={session}>{children}</SessionContext>;
}

export function useSession(): Session {
  const session = use(SessionContext);
  if (!session) {
    throw new Error("useSession doit être utilisé dans un <SessionProvider>.");
  }

  return session;
}
