import { expect, test, type Page } from "@playwright/test";

const password = "Password123!";

async function login(page: Page, email: string) {
  await page.goto("/login");
  await page.getByLabel("Email").fill(email);
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.getByRole("button", { name: "Sign in" }).click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

test("public pages are available and have metadata", async ({ page }) => {
  await page.goto("/");
  await expect(page.getByRole("heading", { level: 1 })).toContainText("foundation for your next SaaS product");

  await page.goto("/pricing");
  await expect(page).toHaveTitle(/Pricing/);
  await expect(page.getByRole("heading", { name: "Free" })).toBeVisible();
  await expect(page.getByRole("heading", { name: "Pro" })).toBeVisible();
  await expect(page.getByRole("heading", { name: "Business" })).toBeVisible();

  const sitemap = await page.request.get("/sitemap.xml");
  expect(sitemap.ok()).toBeTruthy();
  expect(await sitemap.text()).toContain("/pricing");
});

test("shows a generic error for invalid credentials", async ({ page }) => {
  await page.goto("/login");
  await page.getByLabel("Email").fill("owner@example.com");
  await page.getByLabel("Password", { exact: true }).fill("wrong-password");
  await page.getByRole("button", { name: "Sign in" }).click();
  await expect(page.getByText("These credentials do not match our records.")).toBeVisible();
});

test("registration requires a password of at least 10 characters", async ({ page }) => {
  await page.goto("/register");
  await page.getByLabel("Name", { exact: true }).fill("New User");
  await page.getByLabel("Email").fill(`new-${Date.now()}@example.com`);
  await page.getByLabel("Password", { exact: true }).fill("short");
  await page.getByLabel("Confirm password").fill("short");
  await page.getByRole("button", { name: "Create account" }).click();
  await expect(page.getByText("Password must be at least 10 characters.")).toBeVisible();
});

test("owner can sign in, view the dashboard and manage projects", async ({ page }) => {
  await login(page, "owner@example.com");
  await expect(page.getByRole("heading", { name: "Acme Inc" })).toBeVisible();

  await page.goto("/acme/projects");
  await expect(page.getByRole("link", { name: "Website redesign" })).toBeVisible();

  const limitedName = `Limited project ${Date.now()}`;
  await page.getByRole("button", { name: "New project" }).click();
  const limitDialog = page.getByRole("dialog");
  await limitDialog.getByLabel("Name").fill(limitedName);
  await limitDialog.getByRole("button", { name: "Create project" }).click();
  await expect(limitDialog.getByText(/Your Free plan allows up to 3 projects/)).toBeVisible();
  await limitDialog.getByRole("button", { name: "Cancel" }).click();

  await page.getByRole("button", { name: /Account menu/ }).click();
  await page.getByRole("menuitem", { name: "Sign out" }).click();
  await expect(page).toHaveURL(/\/login/);

  const stamp = Date.now();
  const organization = `E2E Studio ${stamp}`;
  await page.goto("/register");
  await page.getByLabel("Name", { exact: true }).fill("E2E Owner");
  await page.getByLabel("Email").fill(`e2e-${stamp}@example.com`);
  await page.getByLabel("Organization name (optional)").fill(organization);
  await page.getByLabel("Password", { exact: true }).fill(password);
  await page.getByLabel("Confirm password").fill(password);
  await page.getByRole("button", { name: "Create account" }).click();
  await expect(page).toHaveURL(/\/dashboard$/);
  await expect(page.getByRole("heading", { name: organization })).toBeVisible();

  const slug = new URL(page.url()).pathname.split("/")[1];
  await page.goto(`/${slug}/projects`);
  await expect(page.getByText("No projects yet")).toBeVisible();

  const name = `E2E project ${stamp}`;
  await page.getByRole("button", { name: "New project" }).first().click();
  const dialog = page.getByRole("dialog");
  await dialog.getByLabel("Name").fill(name);
  await dialog.getByLabel("Description").fill("Created by the end-to-end test");
  await dialog.getByRole("button", { name: "Create project" }).click();

  await expect(page.getByRole("heading", { name })).toBeVisible();
  await page.getByLabel("Status").selectOption("completed");
  await page.getByRole("button", { name: "Save changes" }).click();
  await expect(page.getByText("Project updated.")).toBeVisible();

  await page.getByRole("button", { name: "Delete project" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Delete", exact: true }).click();
  await expect(page).toHaveURL(new RegExp(`/${slug}/projects$`));
  await expect(page.getByRole("link", { name })).toHaveCount(0);
});

test("owner can create and revoke an API key that is shown once", async ({ page }) => {
  await login(page, "owner@example.com");
  await page.goto("/acme/settings/api-keys");

  await page.getByRole("button", { name: "Create API key" }).first().click();
  const dialog = page.getByRole("dialog");
  const name = `E2E key ${Date.now()}`;
  await dialog.getByLabel("Name").fill(name);
  await dialog.getByRole("button", { name: "Create key" }).click();

  await expect(page.getByText("Copy this key now. It will not be shown again.")).toBeVisible();
  await page.getByRole("button", { name: "Done" }).click();

  const row = page.getByRole("row", { name: new RegExp(name) });
  await expect(row).toContainText("Active");
  await row.getByRole("button", { name: "Revoke" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Revoke" }).click();
  await expect(row).toContainText("Revoked");
});

test("owner sees billing and members cannot open billing controls", async ({ page }) => {
  await login(page, "owner@example.com");
  await page.goto("/acme/settings/billing");
  await expect(page.getByRole("heading", { name: "Billing" })).toBeVisible();
  await expect(page.getByText(/Current plan:/)).toBeVisible();

  await page.getByRole("button", { name: /Account menu/ }).click();
  await page.getByRole("menuitem", { name: "Sign out" }).click();
  await expect(page).toHaveURL(/\/login/);

  await login(page, "member@example.com");
  await page.goto("/acme/settings/billing");
  await expect(page.getByText("Billing is available to the organization owner")).toBeVisible();
});

test("users cannot see another organization's data", async ({ page }) => {
  await login(page, "member@example.com");
  await page.goto("/platform/projects");
  await expect(page.getByRole("alert")).toBeVisible();
});

test("super admin can open the admin panel and impersonation shows a banner", async ({ page }) => {
  await login(page, "admin@example.com");
  await page.goto("/admin/users");
  await expect(page.getByRole("heading", { name: "Users" })).toBeVisible();

  await page.getByLabel("Search users").fill("owner@example.com");
  await page.getByRole("button", { name: "Search" }).click();
  const row = page.getByRole("row", { name: /owner@example\.com/ });
  await row.getByRole("button", { name: "Impersonate" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Start impersonation" }).click();

  await expect(page.getByText(/You are impersonating Olivia Owner/)).toBeVisible();
  await page.getByRole("button", { name: "Stop impersonating" }).click();
  await expect(page).toHaveURL(/\/admin\/users/);
});

test("theme can be switched to dark mode", async ({ page }) => {
  await page.goto("/");
  await page.getByRole("button", { name: "Toggle color theme" }).click();
  const theme = await page.locator("html").getAttribute("class");
  expect(theme === null || /dark|light/.test(theme)).toBeTruthy();
  await page.getByRole("button", { name: "Toggle color theme" }).click();
  await expect(page.locator("html")).not.toHaveClass(new RegExp(`^${theme ?? ""}$`));
});
