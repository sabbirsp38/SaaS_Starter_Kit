"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useState, type ReactNode } from "react";
import { useQueryClient } from "@tanstack/react-query";
import {
  Bell,
  Building2,
  CreditCard,
  FolderKanban,
  KeyRound,
  LayoutDashboard,
  LogOut,
  Menu,
  Plus,
  ScrollText,
  Settings,
  Shield,
  User,
  Users,
  X,
} from "lucide-react";
import { api, ApiError } from "@/lib/api/client";
import type { Me } from "@/lib/api/types";
import { can, useRequireAuth } from "@/lib/hooks";
import { Button } from "@/components/ui/button";
import { NativeSelect } from "@/components/ui/input";
import { ErrorState, LoadingState } from "@/components/states";
import { ThemeToggle } from "@/components/theme-toggle";
import { Logo } from "@/components/marketing/site-header";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { cn } from "@/lib/utils";
import { ImpersonationBanner } from "./impersonation-banner";
import { NotificationsMenu } from "./notifications-menu";

type NavItem = { href: string; label: string; icon: typeof LayoutDashboard };

function NavLinks({ items, onNavigate }: { items: NavItem[]; onNavigate?: () => void }) {
  const pathname = usePathname();
  return (
    <ul className="space-y-1">
      {items.map((item) => {
        const active = pathname === item.href || pathname.startsWith(`${item.href}/`);
        return (
          <li key={item.href}>
            <Link
              href={item.href}
              onClick={onNavigate}
              aria-current={active ? "page" : undefined}
              className={cn(
                "flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium hover:bg-muted",
                active ? "bg-muted text-foreground" : "text-muted-foreground",
              )}
            >
              <item.icon className="h-4 w-4" aria-hidden="true" />
              {item.label}
            </Link>
          </li>
        );
      })}
    </ul>
  );
}

function organizationLinks(me: Me, org: string): NavItem[] {
  const base = `/${org}`;
  const items: NavItem[] = [
    { href: `${base}/dashboard`, label: "Dashboard", icon: LayoutDashboard },
    { href: `${base}/projects`, label: "Projects", icon: FolderKanban },
    { href: `${base}/settings/general`, label: "General settings", icon: Settings },
    { href: `${base}/settings/members`, label: "Members", icon: Users },
  ];
  if (can(me, org, "billing.view")) items.push({ href: `${base}/settings/billing`, label: "Billing", icon: CreditCard });
  if (can(me, org, "api_keys.manage")) items.push({ href: `${base}/settings/api-keys`, label: "API keys", icon: KeyRound });
  return items;
}

const accountLinks: NavItem[] = [
  { href: "/account/profile", label: "Profile", icon: User },
  { href: "/account/security", label: "Security", icon: Shield },
  { href: "/account/notifications", label: "Notifications", icon: Bell },
];

const adminLinks: NavItem[] = [
  { href: "/admin", label: "Overview", icon: LayoutDashboard },
  { href: "/admin/users", label: "Users", icon: Users },
  { href: "/admin/organizations", label: "Organizations", icon: Building2 },
  { href: "/admin/plans", label: "Plans", icon: CreditCard },
  { href: "/admin/audit-logs", label: "Audit logs", icon: ScrollText },
];

export function AppShell({
  children,
  org,
  section,
}: {
  children: ReactNode;
  org?: string;
  section: "organization" | "account" | "admin";
}) {
  const me = useRequireAuth();
  const pathname = usePathname();
  const router = useRouter();
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);

  async function logout() {
    try {
      await api("/auth/logout", { method: "POST" });
    } finally {
      queryClient.clear();
      router.push("/login");
    }
  }

  if (me.isPending) {
    return (
      <main id="main" className="flex flex-1 items-center justify-center">
        <LoadingState label="Loading your account…" />
      </main>
    );
  }

  if (me.isError || !me.data) {
    if (me.error instanceof ApiError && me.error.status === 401) {
      return (
        <main id="main" className="flex flex-1 items-center justify-center">
          <LoadingState label="Redirecting to sign in…" />
        </main>
      );
    }
    return (
      <main id="main" className="mx-auto w-full max-w-lg p-6">
        <ErrorState error={me.error} onRetry={() => void me.refetch()} />
      </main>
    );
  }

  const user = me.data;
  const currentOrg = org ? user.organizations.find((organization) => organization.slug === org) : undefined;
  const fallbackOrg = user.organizations[0]?.slug;

  let links: NavItem[] = [];
  let heading = "Account";
  if (section === "organization" && org) {
    links = organizationLinks(user, org);
    heading = currentOrg?.name ?? "Organization";
  } else if (section === "account") {
    links = accountLinks;
  } else if (section === "admin") {
    links = adminLinks.map((item) => item);
    heading = "Admin";
  }

  const sidebar = (
    <div className="flex h-full flex-col gap-6">
      <Logo />
      {section !== "admin" && user.organizations.length > 0 ? (
        <div className="space-y-2">
          <label htmlFor="organization-switcher" className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
            Organization
          </label>
          <NativeSelect
            id="organization-switcher"
            value={section === "organization" ? (org ?? "") : ""}
            onChange={(event) => {
              const slug = event.target.value;
              if (slug === "__new") {
                router.push("/organizations/new");
                return;
              }
              if (slug) {
                void api(`/organizations/${slug}/switch`, { method: "POST" }).catch(() => undefined);
                router.push(`/${slug}/dashboard`);
              }
            }}
          >
            {section !== "organization" ? <option value="">Choose an organization</option> : null}
            {section === "organization" && org && !currentOrg ? <option value={org}>{org}</option> : null}
            {user.organizations.map((organization) => (
              <option key={organization.id} value={organization.slug}>
                {organization.name}
              </option>
            ))}
            <option value="__new">+ Create organization</option>
          </NativeSelect>
        </div>
      ) : null}

      <nav aria-label={heading} className="space-y-6">
        <div>
          <p className="mb-2 px-3 text-xs font-medium uppercase tracking-wide text-muted-foreground">{heading}</p>
          {section === "organization" && org && !currentOrg ? (
            <p className="px-3 text-sm text-muted-foreground">You do not have access to this organization.</p>
          ) : (
            <NavLinks items={links} onNavigate={() => setOpen(false)} />
          )}
        </div>
        {section !== "account" ? (
          <div>
            <p className="mb-2 px-3 text-xs font-medium uppercase tracking-wide text-muted-foreground">Account</p>
            <NavLinks items={accountLinks} onNavigate={() => setOpen(false)} />
          </div>
        ) : fallbackOrg ? (
          <div>
            <NavLinks items={[{ href: `/${fallbackOrg}/dashboard`, label: "Back to dashboard", icon: LayoutDashboard }]} onNavigate={() => setOpen(false)} />
          </div>
        ) : null}
        {user.user.is_super_admin && section !== "admin" ? (
          <NavLinks items={[{ href: "/admin", label: "Admin panel", icon: Shield }]} onNavigate={() => setOpen(false)} />
        ) : null}
        {section === "admin" && fallbackOrg ? (
          <NavLinks items={[{ href: `/${fallbackOrg}/dashboard`, label: "Back to dashboard", icon: LayoutDashboard }]} onNavigate={() => setOpen(false)} />
        ) : null}
      </nav>

      <div className="mt-auto">
        <Link href="/organizations/new" className="flex items-center gap-2 px-3 py-2 text-sm text-muted-foreground hover:text-foreground">
          <Plus className="h-4 w-4" aria-hidden="true" />
          New organization
        </Link>
      </div>
    </div>
  );

  return (
    <div className="flex min-h-screen flex-col">
      <ImpersonationBanner me={user} />
      <div className="flex flex-1">
        <aside className="hidden w-64 shrink-0 border-r border-border bg-card p-4 lg:block">{sidebar}</aside>
        {open ? (
          <div className="fixed inset-0 z-40 lg:hidden">
            <button type="button" className="absolute inset-0 bg-black/50" aria-label="Close navigation" onClick={() => setOpen(false)} />
            <div role="dialog" aria-modal="true" aria-label="Navigation" className="relative h-full w-72 max-w-[85vw] overflow-y-auto border-r border-border bg-card p-4">
              <Button variant="ghost" size="icon" className="absolute right-2 top-2" aria-label="Close navigation" onClick={() => setOpen(false)}>
                <X aria-hidden="true" />
              </Button>
              {sidebar}
            </div>
          </div>
        ) : null}
        <div className="flex min-w-0 flex-1 flex-col">
          <header className="flex h-16 items-center justify-between gap-2 border-b border-border bg-card px-4 sm:px-6">
            <div className="flex items-center gap-2">
              <Button variant="ghost" size="icon" className="lg:hidden" aria-label="Open navigation" aria-expanded={open} onClick={() => setOpen(true)}>
                <Menu aria-hidden="true" />
              </Button>
              <span className="truncate text-sm text-muted-foreground">{heading}</span>
            </div>
            <div className="flex items-center gap-1">
              <NotificationsMenu />
              <ThemeToggle />
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button variant="ghost" className="max-w-48 gap-2" aria-label={`Account menu for ${user.user.name}`}>
                    <span className="flex h-7 w-7 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground">
                      {user.user.name.slice(0, 1).toUpperCase()}
                    </span>
                    <span className="hidden truncate sm:inline">{user.user.name}</span>
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                  <DropdownMenuLabel>
                    <span className="block">{user.user.name}</span>
                    <span className="block truncate text-xs font-normal text-muted-foreground">{user.user.email}</span>
                  </DropdownMenuLabel>
                  <DropdownMenuSeparator />
                  <DropdownMenuItem asChild>
                    <Link href="/account/profile">Profile</Link>
                  </DropdownMenuItem>
                  <DropdownMenuItem asChild>
                    <Link href="/account/security">Security</Link>
                  </DropdownMenuItem>
                  {user.user.is_super_admin ? (
                    <DropdownMenuItem asChild>
                      <Link href="/admin">Admin panel</Link>
                    </DropdownMenuItem>
                  ) : null}
                  <DropdownMenuSeparator />
                  <DropdownMenuItem onSelect={() => void logout()}>
                    <LogOut className="h-4 w-4" aria-hidden="true" />
                    Sign out
                  </DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenu>
            </div>
          </header>
          <main id="main" key={pathname} className="mx-auto w-full max-w-6xl flex-1 p-4 sm:p-6 lg:p-8">
            {!user.user.email_verified ? (
              <div className="mb-6 flex flex-col gap-2 rounded-lg border border-border bg-muted px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                <span>Please verify your email address. Check your inbox for the verification link.</span>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={async () => {
                    await api("/auth/email/verification-notification", { method: "POST" }).catch(() => undefined);
                  }}
                >
                  Resend verification email
                </Button>
              </div>
            ) : null}
            {children}
          </main>
        </div>
      </div>
    </div>
  );
}
