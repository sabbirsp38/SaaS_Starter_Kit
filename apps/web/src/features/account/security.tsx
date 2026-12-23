"use client";

import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { toast } from "sonner";
import { api, errorMessage } from "@/lib/api/client";
import type { SessionItem } from "@/lib/api/types";
import { meKey, useMe } from "@/lib/hooks";
import { EmptyState, FieldError, FormError, PageHeader, QueryState } from "@/components/states";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { formatDate, titleCase } from "@/lib/utils";
import { applyServerErrors, SocialButtons } from "@/features/auth/auth-helpers";
import { useRouter, useSearchParams } from "next/navigation";
import { oauthErrorMessage } from "@/features/auth/auth-helpers";

const passwordSchema = z
  .object({
    current_password: z.string(),
    password: z.string().min(10, "Password must be at least 10 characters."),
    password_confirmation: z.string(),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ["password_confirmation"],
    message: "Passwords do not match.",
  });

function PasswordCard({ hasPassword }: { hasPassword: boolean }) {
  const [formError, setFormError] = useState<string | null>(null);
  const form = useForm<z.infer<typeof passwordSchema>>({
    resolver: zodResolver(passwordSchema),
    defaultValues: { current_password: "", password: "", password_confirmation: "" },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    if (hasPassword && !values.current_password) {
      form.setError("current_password", { message: "Enter your current password." });
      return;
    }
    try {
      const result = await api<{ message: string }>("/me/password", {
        method: "PUT",
        body: hasPassword ? values : { password: values.password, password_confirmation: values.password_confirmation },
      });
      form.reset();
      toast.success(result.data.message);
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  return (
    <Card>
      <CardHeader>
        <CardTitle>{hasPassword ? "Change password" : "Set a password"}</CardTitle>
        <CardDescription>Changing your password signs out your other sessions.</CardDescription>
      </CardHeader>
      <CardContent>
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          <FormError message={formError} />
          {hasPassword ? (
            <div className="space-y-2">
              <Label htmlFor="current_password">Current password</Label>
              <Input id="current_password" type="password" autoComplete="current-password" {...form.register("current_password")} />
              <FieldError id="current-password-error" message={form.formState.errors.current_password?.message} />
            </div>
          ) : null}
          <div className="space-y-2">
            <Label htmlFor="new-password">New password</Label>
            <Input id="new-password" type="password" autoComplete="new-password" {...form.register("password")} />
            <FieldError id="new-password-error" message={form.formState.errors.password?.message} />
          </div>
          <div className="space-y-2">
            <Label htmlFor="confirm-password">Confirm new password</Label>
            <Input id="confirm-password" type="password" autoComplete="new-password" {...form.register("password_confirmation")} />
            <FieldError id="confirm-password-error" message={form.formState.errors.password_confirmation?.message} />
          </div>
          <Button type="submit" disabled={form.formState.isSubmitting}>
            {form.formState.isSubmitting ? "Saving…" : "Update password"}
          </Button>
        </form>
      </CardContent>
    </Card>
  );
}

function RecoveryCodes({ codes, onClose }: { codes: string[] | null; onClose: () => void }) {
  return (
    <Dialog open={codes !== null} onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Save your recovery codes</DialogTitle>
          <DialogDescription>
            These codes are shown only once. Store them somewhere safe. Each code can be used once if you lose access to your authenticator.
          </DialogDescription>
        </DialogHeader>
        <ul className="grid grid-cols-2 gap-2 rounded-md bg-muted p-4 font-mono text-sm">
          {codes?.map((code) => (
            <li key={code}>{code}</li>
          ))}
        </ul>
        <DialogFooter>
          <Button
            variant="outline"
            onClick={async () => {
              await navigator.clipboard.writeText((codes ?? []).join("\n"));
              toast.success("Recovery codes copied.");
            }}
          >
            Copy codes
          </Button>
          <Button onClick={onClose}>I have saved these codes</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function TwoFactorCard({ enabled, hasPassword }: { enabled: boolean; hasPassword: boolean }) {
  const queryClient = useQueryClient();
  const [setup, setSetup] = useState<{ secret: string; otpauth_url: string } | null>(null);
  const [code, setCode] = useState("");
  const [codes, setCodes] = useState<string[] | null>(null);
  const [password, setPassword] = useState("");
  const [confirmAction, setConfirmAction] = useState<"disable" | "regenerate" | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function start() {
    setError(null);
    setBusy(true);
    try {
      const result = await api<{ secret: string; otpauth_url: string }>("/me/two-factor", { method: "POST" });
      setSetup(result.data);
    } catch (cause) {
      setError(errorMessage(cause));
    } finally {
      setBusy(false);
    }
  }

  async function confirm() {
    setError(null);
    setBusy(true);
    try {
      const result = await api<{ recovery_codes: string[] }>("/me/two-factor/confirm", { method: "POST", body: { code } });
      setCodes(result.data.recovery_codes);
      setSetup(null);
      setCode("");
      await queryClient.invalidateQueries({ queryKey: meKey });
      toast.success("Two-factor authentication enabled.");
    } catch (cause) {
      setError(errorMessage(cause));
    } finally {
      setBusy(false);
    }
  }

  async function confirmedAction() {
    if (!confirmAction) return;
    setError(null);
    setBusy(true);
    try {
      if (confirmAction === "disable") {
        await api("/me/two-factor", { method: "DELETE", body: hasPassword ? { password } : {} });
        toast.success("Two-factor authentication disabled.");
      } else {
        const result = await api<{ recovery_codes: string[] }>("/me/two-factor/recovery-codes", { method: "POST", body: hasPassword ? { password } : {} });
        setCodes(result.data.recovery_codes);
      }
      setConfirmAction(null);
      setPassword("");
      await queryClient.invalidateQueries({ queryKey: meKey });
    } catch (cause) {
      setError(errorMessage(cause));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Card>
      <CardHeader>
        <div className="flex items-center justify-between gap-2">
          <CardTitle>Two-factor authentication</CardTitle>
          <Badge variant={enabled ? "success" : "secondary"}>{enabled ? "Enabled" : "Disabled"}</Badge>
        </div>
        <CardDescription>Require a code from an authenticator app when you sign in.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {!confirmAction ? <FormError message={error} /> : null}
        {!enabled && !setup ? (
          <Button onClick={() => void start()} disabled={busy}>
            {busy ? "Starting…" : "Enable two-factor authentication"}
          </Button>
        ) : null}
        {setup ? (
          <div className="space-y-4">
            <p className="text-sm">Add this setup key to your authenticator app, then enter the 6-digit code it generates.</p>
            <div>
              <p className="text-xs text-muted-foreground">Setup key</p>
              <code className="block break-all rounded-md bg-muted px-3 py-2 font-mono text-sm">{setup.secret}</code>
            </div>
            <a href={setup.otpauth_url} className="text-sm text-primary hover:underline">
              Open in authenticator app
            </a>
            <form
              className="space-y-2"
              onSubmit={(event) => {
                event.preventDefault();
                void confirm();
              }}
            >
              <Label htmlFor="totp-code">Authentication code</Label>
              <Input id="totp-code" inputMode="numeric" autoComplete="one-time-code" value={code} onChange={(event) => setCode(event.target.value)} />
              <div className="flex gap-2">
                <Button type="submit" disabled={busy || code.trim() === ""}>
                  Confirm
                </Button>
                <Button variant="outline" onClick={() => setSetup(null)}>
                  Cancel
                </Button>
              </div>
            </form>
          </div>
        ) : null}
        {enabled ? (
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" onClick={() => setConfirmAction("regenerate")}>
              Generate new recovery codes
            </Button>
            <Button variant="destructive" onClick={() => setConfirmAction("disable")}>
              Disable
            </Button>
          </div>
        ) : null}
      </CardContent>

      <Dialog open={confirmAction !== null} onOpenChange={(open) => !open && setConfirmAction(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{confirmAction === "disable" ? "Disable two-factor authentication?" : "Generate new recovery codes?"}</DialogTitle>
            <DialogDescription>
              {hasPassword ? "Enter your password to continue." : "Confirm to continue."}
              {confirmAction === "regenerate" ? " Your previous recovery codes will stop working." : ""}
            </DialogDescription>
          </DialogHeader>
          <FormError message={error} />
          {hasPassword ? (
            <div className="space-y-2">
              <Label htmlFor="two-factor-password">Password</Label>
              <Input id="two-factor-password" type="password" autoComplete="current-password" value={password} onChange={(event) => setPassword(event.target.value)} />
            </div>
          ) : null}
          <DialogFooter>
            <Button variant="outline" onClick={() => setConfirmAction(null)}>
              Cancel
            </Button>
            <Button variant={confirmAction === "disable" ? "destructive" : "default"} disabled={busy || (hasPassword && !password)} onClick={() => void confirmedAction()}>
              Confirm
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <RecoveryCodes codes={codes} onClose={() => setCodes(null)} />
    </Card>
  );
}

function SessionsCard() {
  const queryClient = useQueryClient();
  const router = useRouter();
  const sessions = useQuery({
    queryKey: ["sessions"],
    queryFn: async () => (await api<SessionItem[]>("/me/sessions")).data,
  });

  const revoke = useMutation({
    mutationFn: (id: string) => api(`/me/sessions/${id}`, { method: "DELETE" }),
    onSuccess: async (_, id) => {
      const target = sessions.data?.find((session) => session.id === id);
      if (target?.is_current) {
        queryClient.clear();
        router.push("/login");
        router.refresh();
        return;
      }
      toast.success("Session revoked.");
      await queryClient.invalidateQueries({ queryKey: ["sessions"] });
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  const revokeOthers = useMutation({
    mutationFn: () => api("/me/sessions", { method: "DELETE" }),
    onSuccess: async () => {
      toast.success("Other sessions signed out.");
      await queryClient.invalidateQueries({ queryKey: ["sessions"] });
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  return (
    <Card>
      <CardHeader className="gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <CardTitle>Active sessions</CardTitle>
          <CardDescription>Devices that are signed in to your account. A revoked session is signed out on its next request.</CardDescription>
        </div>
        <Button variant="outline" size="sm" onClick={() => revokeOthers.mutate()} disabled={revokeOthers.isPending}>
          Sign out other sessions
        </Button>
      </CardHeader>
      <CardContent>
        <QueryState
          query={sessions}
          loadingLabel="Loading sessions…"
          isEmpty={(items) => items.length === 0}
          empty={<EmptyState title="No active sessions" />}
        >
          {(items) => (
            <ul className="divide-y divide-border">
              {items.map((session) => (
                <li key={session.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <p className="font-medium">
                      {session.device} {session.is_current ? <Badge variant="success">This device</Badge> : null}
                    </p>
                    <p className="text-sm text-muted-foreground">
                      {session.ip_address ?? "Unknown IP"} · Last active {formatDate(session.last_active_at)}
                    </p>
                  </div>
                  <Button variant="outline" size="sm" disabled={revoke.isPending} onClick={() => revoke.mutate(session.id)}>
                    {session.is_current ? "Sign out" : "Revoke"}
                  </Button>
                </li>
              ))}
            </ul>
          )}
        </QueryState>
      </CardContent>
    </Card>
  );
}

type SocialAccount = { provider: string; email: string | null; linked_at: string | null };

function SocialCard() {
  const queryClient = useQueryClient();
  const accounts = useQuery({
    queryKey: ["social-accounts"],
    queryFn: async () => api<SocialAccount[]>("/me/social-accounts"),
  });

  const unlink = useMutation({
    mutationFn: (provider: string) => api(`/me/social-accounts/${provider}`, { method: "DELETE" }),
    onSuccess: async () => {
      toast.success("Account unlinked.");
      await queryClient.invalidateQueries({ queryKey: ["social-accounts"] });
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  return (
    <Card>
      <CardHeader>
        <CardTitle>Connected accounts</CardTitle>
        <CardDescription>Sign in with Google or GitHub.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <QueryState
          query={accounts}
          loadingLabel="Loading connected accounts…"
          isEmpty={(result) => result.data.length === 0}
          empty={<p className="text-sm text-muted-foreground">No connected accounts.</p>}
        >
          {(result) => (
            <ul className="divide-y divide-border">
              {result.data.map((account) => (
                <li key={account.provider} className="flex items-center justify-between gap-3 py-3">
                  <div>
                    <p className="font-medium">{titleCase(account.provider)}</p>
                    <p className="text-sm text-muted-foreground">{account.email}</p>
                  </div>
                  <Button variant="outline" size="sm" disabled={unlink.isPending} onClick={() => unlink.mutate(account.provider)}>
                    Unlink
                  </Button>
                </li>
              ))}
            </ul>
          )}
        </QueryState>
        <SocialButtons intent="link" />
      </CardContent>
    </Card>
  );
}

export function SecurityPage() {
  const me = useMe();
  const params = useSearchParams();
  const notice = params.get("linked") ? `${titleCase(params.get("linked") ?? "")} was linked to your account.` : null;
  const error = oauthErrorMessage(params.get("error"));

  return (
    <>
      <PageHeader title="Security" description="Manage your password, two-factor authentication, sessions and connected accounts." />
      {notice ? (
        <p role="status" className="mb-6 rounded-md border border-border bg-muted px-4 py-3 text-sm">
          {notice}
        </p>
      ) : null}
      {error ? (
        <div className="mb-6">
          <FormError message={error} />
        </div>
      ) : null}
      <QueryState query={me} loadingLabel="Loading security settings…">
        {(data) => (
          <div className="grid gap-6 lg:grid-cols-2">
            <div className="space-y-6">
              <PasswordCard hasPassword={data.user.has_password} />
              <TwoFactorCard enabled={data.user.two_factor_enabled} hasPassword={data.user.has_password} />
            </div>
            <div className="space-y-6">
              <SessionsCard />
              <SocialCard />
            </div>
          </div>
        )}
      </QueryState>
    </>
  );
}
