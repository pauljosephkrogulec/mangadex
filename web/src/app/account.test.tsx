import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

import { SessionProvider } from "@/components/session-provider";
import { SiteHeader } from "@/components/site-header";
import * as api from "@/lib/api";

import LoginPage from "./login/page";
import RegisterPage from "./register/page";
import VerifyEmailPage from "./verify-email/page";

const push = vi.hoisted(() => vi.fn());

vi.mock("next/navigation", () => ({
  useRouter: () => ({ push }),
  useSearchParams: () => new URLSearchParams("id=1&_hash=abc"),
}));
vi.mock("@/lib/api", { spy: true });

const guts = { username: "guts", roles: ["ROLE_USER"] };

beforeEach(() => {
  vi.resetAllMocks();
  vi.mocked(api.fetchCurrentUser).mockResolvedValue(null);
});

function renderWithSession(page: React.ReactNode) {
  render(
    <SessionProvider>
      <SiteHeader />
      {page}
    </SessionProvider>,
  );
}

describe("Connexion", () => {
  async function submitLogin() {
    renderWithSession(<LoginPage />);
    await screen.findByRole("link", { name: "Se connecter" });
    await userEvent.type(screen.getByLabelText("Nom d'utilisateur"), "guts");
    await userEvent.type(screen.getByLabelText("Mot de passe"), "dragonslayer");
    await userEvent.click(screen.getByRole("button", { name: "Se connecter" }));
  }

  it("connecte, affiche le compte et revient à l'accueil", async () => {
    vi.mocked(api.login).mockResolvedValue();
    vi.mocked(api.fetchCurrentUser).mockResolvedValueOnce(null).mockResolvedValue(guts);

    await submitLogin();

    expect(await screen.findByText("guts")).toBeInTheDocument();
    expect(api.login).toHaveBeenCalledWith("guts", "dragonslayer");
    expect(push).toHaveBeenCalledWith("/");
  });

  it("affiche le refus de l'API et permet de réessayer", async () => {
    vi.mocked(api.login).mockRejectedValue(new api.ApiError("Identifiants invalides.", 401));

    await submitLogin();

    expect(await screen.findByRole("alert")).toHaveTextContent("Identifiants invalides.");
    expect(screen.getByRole("button", { name: "Se connecter" })).toBeEnabled();
    expect(push).not.toHaveBeenCalled();
  });
});

describe("Déconnexion", () => {
  it("redevient visiteur", async () => {
    vi.mocked(api.fetchCurrentUser).mockResolvedValue(guts);
    vi.mocked(api.logout).mockResolvedValue();
    renderWithSession(null);

    await userEvent.click(await screen.findByRole("button", { name: "Se déconnecter" }));

    expect(await screen.findByRole("link", { name: "Se connecter" })).toBeInTheDocument();
  });

  it("reste connecté si l'API échoue", async () => {
    vi.mocked(api.fetchCurrentUser).mockResolvedValue(guts);
    vi.mocked(api.logout).mockRejectedValue(new api.ApiError("Panne.", 500));
    renderWithSession(null);

    await userEvent.click(await screen.findByRole("button", { name: "Se déconnecter" }));

    expect(await screen.findByRole("alert")).toHaveTextContent("Panne.");
    expect(screen.getByText("guts")).toBeInTheDocument();
  });
});

describe("Inscription", () => {
  async function submitRegistration() {
    render(<RegisterPage />);
    await userEvent.type(screen.getByLabelText("Nom d'utilisateur"), "guts");
    await userEvent.type(screen.getByLabelText("Email"), "guts@example.com");
    await userEvent.type(screen.getByLabelText("Mot de passe"), "dragonslayer");
    await userEvent.click(screen.getByRole("button", { name: "Créer mon compte" }));
  }

  it("invite à ouvrir le lien reçu par email", async () => {
    vi.mocked(api.register).mockResolvedValue();

    await submitRegistration();

    expect(await screen.findByRole("status")).toHaveTextContent("guts@example.com");
    expect(api.register).toHaveBeenCalledWith({
      username: "guts",
      email: "guts@example.com",
      plainPassword: "dragonslayer",
    });
  });

  it("affiche l'erreur de l'API sous le champ concerné", async () => {
    vi.mocked(api.register).mockRejectedValue(
      new api.ApiError("…", 422, { username: "Ce nom d'utilisateur est déjà pris." }),
    );

    await submitRegistration();

    expect(await screen.findByText("Ce nom d'utilisateur est déjà pris.")).toBeInTheDocument();
    expect(screen.getByLabelText("Nom d'utilisateur")).toBeInvalid();
  });
});

describe("Confirmation de l'email", () => {
  it("transmet le lien signé à l'API", async () => {
    vi.mocked(api.verifyEmail).mockResolvedValue();
    render(<VerifyEmailPage />);

    expect(await screen.findByText(/adresse email est confirmée/)).toBeInTheDocument();
    expect(api.verifyEmail).toHaveBeenCalledWith("id=1&_hash=abc");
  });

  it("affiche l'erreur d'un lien expiré", async () => {
    vi.mocked(api.verifyEmail).mockRejectedValue(new api.ApiError("Lien expiré.", 422));
    render(<VerifyEmailPage />);

    expect(await screen.findByRole("alert")).toHaveTextContent("Lien expiré.");
  });
});
