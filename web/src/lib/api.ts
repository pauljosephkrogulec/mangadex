/**
 * Appels à l'API Symfony depuis le navigateur. L'API est sur la même origine (Caddy en local, rewrite
 * Next.js sur Vercel) : les cookies httpOnly de connexion partent donc tout seuls.
 */

export interface CurrentUser {
  username: string;
  roles: string[];
}

export interface Registration {
  username: string;
  email: string;
  plainPassword: string;
}

const DEFAULT_ERROR = "Le service est indisponible. Réessaie dans un instant.";

export class ApiError extends Error {
  constructor(
    message: string,
    /** 0 si l'API n'a pas pu être jointe. */
    readonly status: number,
    /** Erreurs de validation, par nom de champ. */
    readonly fieldErrors: Record<string, string> = {},
  ) {
    super(message);
    this.name = "ApiError";
  }
}

export function errorMessage(error: unknown): string {
  return error instanceof ApiError ? error.message : DEFAULT_ERROR;
}

async function send(path: string, method: "GET" | "POST", body?: object): Promise<Response> {
  try {
    return await fetch(path, {
      method,
      cache: "no-store",
      headers: {
        Accept: "application/json",
        // Le site est en français : les messages de l'API et les emails doivent l'être aussi.
        "Accept-Language": "fr",
        ...(body && { "Content-Type": "application/json" }),
      },
      ...(body && { body: JSON.stringify(body) }),
    });
  } catch {
    throw new ApiError(DEFAULT_ERROR, 0);
  }
}

/**
 * Deux formats d'erreur : problem+json (`detail`, `violations`) partout, sauf le 401 du login (`message`).
 */
async function toApiError(response: Response): Promise<ApiError> {
  // Au-delà de 500, le détail est technique : inutile au visiteur.
  if (response.status >= 500) {
    return new ApiError(DEFAULT_ERROR, response.status);
  }

  let problem: {
    detail?: string;
    message?: string;
    violations?: { propertyPath: string; message: string }[];
  };
  try {
    problem = (await response.json()) as typeof problem;
  } catch {
    return new ApiError(DEFAULT_ERROR, response.status);
  }

  const fieldErrors: Record<string, string> = {};
  for (const { propertyPath, message } of problem.violations ?? []) {
    // Une seule erreur à la fois par champ : la première.
    fieldErrors[propertyPath] ??= message;
  }

  return new ApiError(
    problem.detail ?? problem.message ?? DEFAULT_ERROR,
    response.status,
    fieldErrors,
  );
}

async function sendOrThrow(...args: Parameters<typeof send>): Promise<Response> {
  const response = await send(...args);
  if (!response.ok) {
    throw await toApiError(response);
  }

  return response;
}

/**
 * Un seul onglet à la fois : l'API prend un refresh token présenté deux fois pour un vol et révoque
 * toute la session. Hors contexte sécurisé, `navigator.locks` n'existe pas.
 */
async function withRefreshLock(callback: () => Promise<Response>): Promise<Response> {
  const { locks } = navigator as Partial<Navigator>;

  return await (locks ? locks.request("auth-refresh", callback) : callback());
}

/**
 * Requête authentifiée : si le JWT (15 min) a expiré, le renouvelle puis recommence.
 */
async function sendAuthenticated(...args: Parameters<typeof send>): Promise<Response> {
  const response = await send(...args);
  if (response.status !== 401) {
    return response;
  }

  return withRefreshLock(async () => {
    // Un autre onglet a pu renouveler le JWT pendant l'attente du verrou.
    const retried = await send(...args);
    if (retried.status !== 401) {
      return retried;
    }

    const refreshed = await send("/api/token/refresh", "POST");

    return refreshed.ok ? send(...args) : retried;
  });
}

/** Le compte connecté, ou `null` pour un visiteur. */
export async function fetchCurrentUser(): Promise<CurrentUser | null> {
  const response = await sendAuthenticated("/api/me", "GET");
  if (response.status === 401) {
    return null;
  }
  if (!response.ok) {
    throw await toApiError(response);
  }

  return (await response.json()) as CurrentUser;
}

export async function login(username: string, password: string): Promise<void> {
  await sendOrThrow("/api/login", "POST", { username, password });
}

export async function logout(): Promise<void> {
  await sendOrThrow("/api/logout", "POST");
}

export async function register(registration: Registration): Promise<void> {
  await sendOrThrow("/api/register", "POST", registration);
}

/** @param query query string signée du lien reçu par email, transmise telle quelle */
export async function verifyEmail(query: string): Promise<void> {
  await sendOrThrow(`/api/verify-email?${query}`, "GET");
}
