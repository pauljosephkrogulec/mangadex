import { expect, test } from "@playwright/test";

// Sans créer de compte : la stack de CI n'a pas de boîte mail pour ouvrir le lien de confirmation.
test.describe("Compte", () => {
  test("un visiteur passe de l'accueil à la connexion puis à l'inscription", async ({ page }) => {
    await page.goto("/");

    await page
      .getByRole("navigation", { name: "Compte" })
      .getByRole("link", { name: "Se connecter" })
      .click();
    await expect(page.getByRole("heading", { level: 1, name: "Se connecter" })).toBeVisible();

    await page.getByRole("main").getByRole("link", { name: "Créer un compte" }).click();
    await expect(page.getByRole("heading", { level: 1, name: "Créer un compte" })).toBeVisible();
    await expect(page.getByRole("textbox", { name: "Mot de passe" })).toHaveAttribute(
      "type",
      "password",
    );
  });
});
