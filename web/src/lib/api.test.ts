import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { ApiError, fetchCurrentUser, login, register } from "./api";

const guts = { username: "guts", roles: ["ROLE_USER"] };
const fetchMock = vi.fn<(path: string, init?: RequestInit) => Promise<Response>>();

const json = (body: unknown, status = 200) => Promise.resolve(Response.json(body, { status }));
const empty = (status: number) => Promise.resolve(new Response(null, { status }));
const calls = () => fetchMock.mock.calls.map(([path]) => path);

beforeEach(() => {
  vi.stubGlobal("fetch", fetchMock);
});

afterEach(() => {
  vi.unstubAllGlobals();
  fetchMock.mockReset();
});

describe("fetchCurrentUser", () => {
  it("renvoie le compte connecté sans renouveler le JWT", async () => {
    fetchMock.mockReturnValueOnce(json(guts));

    await expect(fetchCurrentUser()).resolves.toEqual(guts);
    expect(calls()).toEqual(["/api/me"]);
  });

  it("renouvelle un JWT expiré puis recommence", async () => {
    fetchMock
      .mockReturnValueOnce(empty(401))
      .mockReturnValueOnce(empty(401))
      .mockReturnValueOnce(empty(204))
      .mockReturnValueOnce(json(guts));

    await expect(fetchCurrentUser()).resolves.toEqual(guts);
    expect(calls()).toEqual(["/api/me", "/api/me", "/api/token/refresh", "/api/me"]);
  });

  it("ne renouvelle pas le JWT si un autre onglet vient de le faire", async () => {
    const request = vi.fn((_name: string, callback: () => unknown) => callback());
    vi.stubGlobal("navigator", { locks: { request } });
    fetchMock.mockReturnValueOnce(empty(401)).mockReturnValueOnce(json(guts));

    await expect(fetchCurrentUser()).resolves.toEqual(guts);
    expect(request).toHaveBeenCalledOnce();
    expect(calls()).not.toContain("/api/token/refresh");
  });

  it("renvoie null pour un visiteur", async () => {
    fetchMock.mockImplementation(() => empty(401));

    await expect(fetchCurrentUser()).resolves.toBeNull();
  });
});

describe("erreurs", () => {
  it("garde le message du login", async () => {
    fetchMock.mockReturnValueOnce(json({ code: 401, message: "Identifiants invalides." }, 401));

    await expect(login("guts", "wrong")).rejects.toEqual(
      new ApiError("Identifiants invalides.", 401),
    );
    // Un mauvais mot de passe n'est pas un JWT expiré.
    expect(calls()).toEqual(["/api/login"]);
  });

  it("range les violations par champ, la première seulement", async () => {
    const violations = [
      { propertyPath: "username", message: "Trop court." },
      { propertyPath: "username", message: "Invalide." },
      { propertyPath: "email", message: "Déjà utilisé." },
    ];
    fetchMock.mockReturnValueOnce(json({ detail: "…", violations }, 422));

    await expect(
      register({ username: "g", email: "guts@example.com", plainPassword: "dragonslayer" }),
    ).rejects.toMatchObject({
      status: 422,
      fieldErrors: { username: "Trop court.", email: "Déjà utilisé." },
    });
  });

  it.each([
    ["réseau coupé", () => Promise.reject(new TypeError("Failed to fetch")), 0],
    ["erreur 500", () => json({ detail: "SQLSTATE…" }, 500), 500],
    ["réponse illisible", () => Promise.resolve(new Response("<html>", { status: 404 })), 404],
  ])("cache le détail technique : %s", async (_case, respond, status) => {
    fetchMock.mockImplementationOnce(respond);

    await expect(login("guts", "dragonslayer")).rejects.toEqual(
      new ApiError("Le service est indisponible. Réessaie dans un instant.", status),
    );
  });
});
