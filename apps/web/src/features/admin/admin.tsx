"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { toast } from "sonner";
import { api, ApiError, errorMessage } from "@/lib/api/client";
import type { AuditLog, Organization, Plan, User } from "@/lib/api/types";
import { useMe } from "@/lib/hooks";
import { EmptyState, ErrorState, FormError, LoadingState, PageHeader, QueryState } from "@/components/states";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input, NativeSelect } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { formatDate, formatMoney, titleCase } from "@/lib/utils";

function AdminGate({ children }: { children: React.ReactNode }) {
  const me = useMe();
  if (me.isPending) return <LoadingState />;
  if (me.data && !me.data.user.is_super_admin) {
    return <ErrorState title="Admin access required" error={new Error("Your account does not have access to the admin panel.")} />;
  }
  return <>{children}</>;
}

type Overview = {
  users: number;
  suspended_users: number;
  organizations: number;
  suspended_organizations: number;
  paid_organizations: number;
  plans: Record<string, number>;
  failed_webhooks: number;
  recent_audit_logs: AuditLog[];
};

type Webhook = {
  id: string;
  provider: string;
  event_id: string;
  type: string;
  status: string;
  attempts: number;
  processed_at: string | null;
  error: string | null;
  created_at: string | null;
};

function AuditTable({ logs }: { logs: AuditLog[] }) {
  if (logs.length === 0) return <EmptyState title="No audit records" />;
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-left text-sm">
        <caption className="sr-only">Audit log</caption>
        <thead className="border-b border-border text-muted-foreground">
          <tr>
            <th scope="col" className="py-3 pr-4 font-medium">Time</th>
            <th scope="col" className="py-3 pr-4 font-medium">Actor</th>
            <th scope="col" className="py-3 pr-4 font-medium">Action</th>
            <th scope="col" className="py-3 pr-4 font-medium">Target</th>
            <th scope="col" className="hidden py-3 pr-4 font-medium md:table-cell">Organization</th>
            <th scope="col" className="py-3 font-medium">IP</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {logs.map((log) => (
            <tr key={log.id}>
              <td className="whitespace-nowrap py-3 pr-4">{formatDate(log.created_at)}</td>
              <td className="py-3 pr-4">
                {log.actor ? (
                  <>
                    <span className="block">{log.actor.name}</span>
                    <span className="block text-xs text-muted-foreground">{log.actor.email}</span>
                  </>
                ) : (
                  "System"
                )}
                {log.impersonator_id ? <Badge variant="warning">Impersonated</Badge> : null}
              </td>
              <td className="py-3 pr-4 font-mono text-xs">{log.action}</td>
              <td className="py-3 pr-4 text-xs">
                {log.target_type ? `${log.target_type.split("\\").pop()} ${log.target_id ?? ""}` : "—"}
              </td>
              <td className="hidden py-3 pr-4 md:table-cell">{log.organization ?? "—"}</td>
              <td className="py-3">{log.ip ?? "—"}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

export function AdminOverview() {
  const overview = useQuery({
    queryKey: ["admin", "overview"],
    queryFn: async () => (await api<Overview>("/admin")).data,
  });
  const webhooks = useQuery({
    queryKey: ["admin", "webhooks"],
    queryFn: async () => (await api<Webhook[]>("/admin/webhooks")).data,
  });

  return (
    <AdminGate>
      <PageHeader title="Admin overview" description="Platform activity, users, organizations and billing events." />
      <QueryState query={overview} loadingLabel="Loading overview…">
        {(data) => (
          <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              {[
                ["Users", data.users],
                ["Suspended users", data.suspended_users],
                ["Organizations", data.organizations],
                ["Suspended organizations", data.suspended_organizations],
                ["Paid organizations", data.paid_organizations],
                ["Failed webhooks", data.failed_webhooks],
              ].map(([label, value]) => (
                <Card key={label}>
                  <CardHeader className="pb-2">
                    <CardDescription>{label}</CardDescription>
                    <p className="text-3xl font-semibold">{value}</p>
                  </CardHeader>
                </Card>
              ))}
            </div>
            <Card>
              <CardHeader>
                <CardTitle>Organizations by plan</CardTitle>
              </CardHeader>
              <CardContent className="flex flex-wrap gap-2">
                {Object.entries(data.plans ?? {}).map(([plan, count]) => (
                  <Badge key={plan} variant="outline">
                    {titleCase(plan)}: {count}
                  </Badge>
                ))}
              </CardContent>
            </Card>
            <Card>
              <CardHeader>
                <CardTitle>Recent audit activity</CardTitle>
              </CardHeader>
              <CardContent>
                <AuditTable logs={data.recent_audit_logs} />
                <Link href="/admin/audit-logs" className="mt-4 inline-block text-sm text-primary hover:underline">
                  View all audit logs
                </Link>
              </CardContent>
            </Card>
          </div>
        )}
      </QueryState>

      <Card className="mt-6">
        <CardHeader>
          <CardTitle>Webhook events</CardTitle>
          <CardDescription>Billing events received from the payment provider, including failures and retries.</CardDescription>
        </CardHeader>
        <CardContent>
          <QueryState
            query={webhooks}
            loadingLabel="Loading webhook events…"
            isEmpty={(items) => items.length === 0}
            empty={<EmptyState title="No webhook events" />}
          >
            {(items) => (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <caption className="sr-only">Webhook events</caption>
                  <thead className="border-b border-border text-muted-foreground">
                    <tr>
                      <th scope="col" className="py-3 pr-4 font-medium">Received</th>
                      <th scope="col" className="py-3 pr-4 font-medium">Event</th>
                      <th scope="col" className="py-3 pr-4 font-medium">Type</th>
                      <th scope="col" className="py-3 pr-4 font-medium">Status</th>
                      <th scope="col" className="py-3 pr-4 font-medium">Attempts</th>
                      <th scope="col" className="py-3 font-medium">Error</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {items.map((event) => (
                      <tr key={event.id}>
                        <td className="whitespace-nowrap py-3 pr-4">{formatDate(event.created_at)}</td>
                        <td className="py-3 pr-4 font-mono text-xs">{event.event_id}</td>
                        <td className="py-3 pr-4">{event.type}</td>
                        <td className="py-3 pr-4">
                          <Badge variant={event.status === "failed" ? "destructive" : event.status === "processed" ? "success" : "secondary"}>{event.status}</Badge>
                        </td>
                        <td className="py-3 pr-4">{event.attempts}</td>
                        <td className="max-w-xs truncate py-3 text-xs text-destructive">{event.error ?? ""}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </QueryState>
        </CardContent>
      </Card>
    </AdminGate>
  );
}

function Pagination({
  previous,
  next,
  canPrevious,
  canNext,
}: {
  previous: () => void;
  next: () => void;
  canPrevious: boolean;
  canNext: boolean;
}) {
  return (
    <nav aria-label="Pagination" className="mt-4 flex justify-between">
      <Button variant="outline" onClick={previous} disabled={!canPrevious}>
        Previous
      </Button>
      <Button variant="outline" onClick={next} disabled={!canNext}>
        Next
      </Button>
    </nav>
  );
}

function useCursor() {
  const [cursor, setCursor] = useState<string | null>(null);
  const [history, setHistory] = useState<(string | null)[]>([]);
  return {
    cursor,
    reset: () => {
      setCursor(null);
      setHistory([]);
    },
    previous: () => {
      const copy = [...history];
      const target = copy.pop() ?? null;
      setHistory(copy);
      setCursor(target);
    },
    next: (value: string | null | undefined) => {
      setHistory([...history, cursor]);
      setCursor(value ?? null);
    },
    canPrevious: history.length > 0,
  };
}

export function AdminUsers() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const me = useMe();
  const [searchInput, setSearchInput] = useState("");
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const paging = useCursor();
  const [suspend, setSuspend] = useState<User | null>(null);
  const [reason, setReason] = useState("");
  const [dialogError, setDialogError] = useState<string | null>(null);
  const [impersonate, setImpersonate] = useState<User | null>(null);

  const users = useQuery({
    queryKey: ["admin", "users", search, status, paging.cursor],
    queryFn: () => api<User[]>("/admin/users", { query: { search, status, cursor: paging.cursor } }),
  });

  const refresh = () => queryClient.invalidateQueries({ queryKey: ["admin"] });

  const suspendUser = useMutation({
    mutationFn: () => api(`/admin/users/${suspend?.id}/suspend`, { method: "POST", body: { reason: reason || undefined } }),
    onSuccess: async () => {
      setSuspend(null);
      setReason("");
      toast.success("User suspended.");
      await refresh();
    },
    onError: (error) => setDialogError(errorMessage(error)),
  });

  const unsuspend = useMutation({
    mutationFn: (id: string) => api(`/admin/users/${id}/unsuspend`, { method: "POST" }),
    onSuccess: async () => {
      toast.success("User unsuspended.");
      await refresh();
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  const startImpersonation = useMutation({
    mutationFn: async (id: string) => (await api<{ redirect: string }>(`/admin/users/${id}/impersonate`, { method: "POST" })).data,
    onSuccess: (data) => {
      queryClient.clear();
      router.push(data.redirect);
    },
    onError: (error) => {
      setImpersonate(null);
      toast.error(errorMessage(error));
    },
  });

  return (
    <AdminGate>
      <PageHeader title="Users" description="Search users, suspend accounts and impersonate users for support." />
      <form
        role="search"
        className="mb-6 flex flex-col gap-2 sm:flex-row"
        onSubmit={(event) => {
          event.preventDefault();
          setSearch(searchInput.trim());
          paging.reset();
        }}
      >
        <label htmlFor="user-search" className="sr-only">
          Search users
        </label>
        <Input id="user-search" placeholder="Search by name or email" value={searchInput} onChange={(event) => setSearchInput(event.target.value)} />
        <label htmlFor="user-status" className="sr-only">
          Filter by status
        </label>
        <NativeSelect
          id="user-status"
          className="sm:w-44"
          value={status}
          onChange={(event) => {
            setStatus(event.target.value);
            paging.reset();
          }}
        >
          <option value="">All users</option>
          <option value="active">Active</option>
          <option value="suspended">Suspended</option>
        </NativeSelect>
        <Button type="submit" variant="outline">
          Search
        </Button>
      </form>

      <QueryState
        query={users}
        loadingLabel="Loading users…"
        isEmpty={(result) => result.data.length === 0}
        empty={<EmptyState title="No users found" />}
      >
        {(result) => (
          <>
            <Card>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <caption className="sr-only">Users</caption>
                    <thead className="border-b border-border bg-muted/50 text-muted-foreground">
                      <tr>
                        <th scope="col" className="px-4 py-3 font-medium">User</th>
                        <th scope="col" className="hidden px-4 py-3 font-medium md:table-cell">Organizations</th>
                        <th scope="col" className="px-4 py-3 font-medium">Status</th>
                        <th scope="col" className="hidden px-4 py-3 font-medium lg:table-cell">Joined</th>
                        <th scope="col" className="px-4 py-3 text-right font-medium">
                          <span className="sr-only">Actions</span>
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {result.data.map((user) => (
                        <tr key={user.id}>
                          <td className="px-4 py-3">
                            <p className="font-medium">
                              {user.name} {user.is_super_admin ? <Badge>Super admin</Badge> : null}
                            </p>
                            <p className="text-muted-foreground">{user.email}</p>
                          </td>
                          <td className="hidden px-4 py-3 md:table-cell">{user.organizations_count ?? 0}</td>
                          <td className="px-4 py-3">
                            <Badge variant={user.suspended_at ? "destructive" : "success"}>{user.suspended_at ? "Suspended" : "Active"}</Badge>
                          </td>
                          <td className="hidden px-4 py-3 lg:table-cell">{formatDate(user.created_at)}</td>
                          <td className="px-4 py-3">
                            <div className="flex flex-wrap justify-end gap-2">
                              {!user.is_super_admin && !user.suspended_at && user.id !== me.data?.user.id ? (
                                <Button size="sm" variant="outline" onClick={() => setImpersonate(user)}>
                                  Impersonate
                                </Button>
                              ) : null}
                              {user.id !== me.data?.user.id ? (
                                user.suspended_at ? (
                                  <Button size="sm" variant="outline" disabled={unsuspend.isPending} onClick={() => unsuspend.mutate(user.id)}>
                                    Unsuspend
                                  </Button>
                                ) : (
                                  <Button size="sm" variant="destructive" onClick={() => setSuspend(user)}>
                                    Suspend
                                  </Button>
                                )
                              ) : null}
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
            <Pagination
              previous={paging.previous}
              next={() => paging.next(result.meta.next_cursor)}
              canPrevious={paging.canPrevious}
              canNext={Boolean(result.meta.next_cursor)}
            />
          </>
        )}
      </QueryState>

      <Dialog open={suspend !== null} onOpenChange={(open) => !open && setSuspend(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Suspend {suspend?.name}?</DialogTitle>
            <DialogDescription>The user will be signed out and cannot sign in until the account is unsuspended. This action is recorded in the audit log.</DialogDescription>
          </DialogHeader>
          <FormError message={dialogError} />
          <div className="space-y-2">
            <Label htmlFor="suspend-reason">Reason (optional)</Label>
            <Input id="suspend-reason" value={reason} onChange={(event) => setReason(event.target.value)} maxLength={500} />
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setSuspend(null)}>
              Cancel
            </Button>
            <Button variant="destructive" disabled={suspendUser.isPending} onClick={() => suspendUser.mutate()}>
              Suspend user
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={impersonate !== null} onOpenChange={(open) => !open && setImpersonate(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Impersonate {impersonate?.name}?</DialogTitle>
            <DialogDescription>You will see the application as this user. A banner will show that impersonation is active, and the action is recorded in the audit log.</DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setImpersonate(null)}>
              Cancel
            </Button>
            <Button disabled={startImpersonation.isPending} onClick={() => impersonate && startImpersonation.mutate(impersonate.id)}>
              Start impersonation
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </AdminGate>
  );
}

export function AdminOrganizations() {
  const queryClient = useQueryClient();
  const [searchInput, setSearchInput] = useState("");
  const [search, setSearch] = useState("");
  const [plan, setPlan] = useState("");
  const paging = useCursor();
  const [details, setDetails] = useState<string | null>(null);
  const [suspend, setSuspend] = useState<Organization | null>(null);

  const organizations = useQuery({
    queryKey: ["admin", "organizations", search, plan, paging.cursor],
    queryFn: () => api<Organization[]>("/admin/organizations", { query: { search, plan, cursor: paging.cursor } }),
  });

  const plans = useQuery({
    queryKey: ["plans"],
    queryFn: async () => (await api<Plan[]>("/plans")).data,
  });

  const detail = useQuery({
    queryKey: ["admin", "organization", details],
    queryFn: async () =>
      (
        await api<{
          organization: Organization;
          owner: User | null;
          members: { id: string; name: string | null; email: string | null; role: string }[];
          subscriptions: { id: string; stripe_id: string; status: string; price: string | null; ends_at: string | null }[];
          subscription: { plan_key: string; interval: string | null; status: string | null; pending_plan_key: string | null };
        }>(`/admin/organizations/${details}`)
      ).data,
    enabled: details !== null,
  });

  const toggle = useMutation({
    mutationFn: ({ id, suspended }: { id: string; suspended: boolean }) =>
      api(`/admin/organizations/${id}/${suspended ? "unsuspend" : "suspend"}`, { method: "POST" }),
    onSuccess: async () => {
      setSuspend(null);
      toast.success("Organization updated.");
      await queryClient.invalidateQueries({ queryKey: ["admin"] });
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  return (
    <AdminGate>
      <PageHeader title="Organizations" description="Search organizations, review subscriptions and suspend organizations." />
      <form
        role="search"
        className="mb-6 flex flex-col gap-2 sm:flex-row"
        onSubmit={(event) => {
          event.preventDefault();
          setSearch(searchInput.trim());
          paging.reset();
        }}
      >
        <label htmlFor="organization-search" className="sr-only">
          Search organizations
        </label>
        <Input id="organization-search" placeholder="Search by name or slug" value={searchInput} onChange={(event) => setSearchInput(event.target.value)} />
        <label htmlFor="organization-plan" className="sr-only">
          Filter by plan
        </label>
        <NativeSelect
          id="organization-plan"
          className="sm:w-44"
          value={plan}
          onChange={(event) => {
            setPlan(event.target.value);
            paging.reset();
          }}
        >
          <option value="">All plans</option>
          {plans.data?.map((item) => (
            <option key={item.key} value={item.key}>
              {item.name}
            </option>
          ))}
        </NativeSelect>
        <Button type="submit" variant="outline">
          Search
        </Button>
      </form>

      <QueryState
        query={organizations}
        loadingLabel="Loading organizations…"
        isEmpty={(result) => result.data.length === 0}
        empty={<EmptyState title="No organizations found" />}
      >
        {(result) => (
          <>
            <Card>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <caption className="sr-only">Organizations</caption>
                    <thead className="border-b border-border bg-muted/50 text-muted-foreground">
                      <tr>
                        <th scope="col" className="px-4 py-3 font-medium">Organization</th>
                        <th scope="col" className="hidden px-4 py-3 font-medium md:table-cell">Owner</th>
                        <th scope="col" className="px-4 py-3 font-medium">Subscription</th>
                        <th scope="col" className="hidden px-4 py-3 font-medium sm:table-cell">Members</th>
                        <th scope="col" className="px-4 py-3 font-medium">Status</th>
                        <th scope="col" className="px-4 py-3 text-right font-medium">
                          <span className="sr-only">Actions</span>
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {result.data.map((organization) => (
                        <tr key={organization.id}>
                          <td className="px-4 py-3">
                            <button type="button" className="font-medium hover:underline" onClick={() => setDetails(organization.id)}>
                              {organization.name}
                            </button>
                            <p className="text-muted-foreground">{organization.slug}</p>
                          </td>
                          <td className="hidden px-4 py-3 md:table-cell">{organization.owner?.email ?? "—"}</td>
                          <td className="px-4 py-3">
                            <span>{titleCase(organization.subscription?.plan_key ?? organization.plan_key)}</span>
                            {organization.subscription?.status ? (
                              <span className="block text-xs text-muted-foreground">
                                {titleCase(organization.subscription.status)}
                                {organization.subscription.interval ? ` · ${organization.subscription.interval}` : ""}
                              </span>
                            ) : null}
                          </td>
                          <td className="hidden px-4 py-3 sm:table-cell">{organization.members_count ?? 0}</td>
                          <td className="px-4 py-3">
                            <Badge variant={organization.suspended_at ? "destructive" : "success"}>{organization.suspended_at ? "Suspended" : "Active"}</Badge>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <div className="flex justify-end gap-2">
                              <Button size="sm" variant="outline" onClick={() => setDetails(organization.id)}>
                                View
                              </Button>
                              {organization.suspended_at ? (
                                <Button size="sm" variant="outline" disabled={toggle.isPending} onClick={() => toggle.mutate({ id: organization.id, suspended: true })}>
                                  Unsuspend
                                </Button>
                              ) : (
                                <Button size="sm" variant="destructive" onClick={() => setSuspend(organization)}>
                                  Suspend
                                </Button>
                              )}
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
            <Pagination
              previous={paging.previous}
              next={() => paging.next(result.meta.next_cursor)}
              canPrevious={paging.canPrevious}
              canNext={Boolean(result.meta.next_cursor)}
            />
          </>
        )}
      </QueryState>

      <Dialog open={details !== null} onOpenChange={(open) => !open && setDetails(null)}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>{detail.data?.organization.name ?? "Organization"}</DialogTitle>
            <DialogDescription>Members and subscription details.</DialogDescription>
          </DialogHeader>
          <QueryState query={detail} loadingLabel="Loading organization…">
            {(data) => (
              <div className="space-y-4 text-sm">
                <dl className="grid grid-cols-2 gap-2">
                  <dt className="text-muted-foreground">Owner</dt>
                  <dd>{data.owner?.email ?? "—"}</dd>
                  <dt className="text-muted-foreground">Plan</dt>
                  <dd>
                    {titleCase(data.subscription.plan_key)}
                    {data.subscription.interval ? ` (${data.subscription.interval})` : ""}
                  </dd>
                  <dt className="text-muted-foreground">Subscription status</dt>
                  <dd>{data.subscription.status ? titleCase(data.subscription.status) : "—"}</dd>
                  <dt className="text-muted-foreground">Pending change</dt>
                  <dd>{data.subscription.pending_plan_key ? titleCase(data.subscription.pending_plan_key) : "None"}</dd>
                </dl>
                <div>
                  <h3 className="mb-2 font-semibold">Subscriptions</h3>
                  {data.subscriptions.length === 0 ? (
                    <p className="text-muted-foreground">No subscription records.</p>
                  ) : (
                    <ul className="space-y-1">
                      {data.subscriptions.map((subscription) => (
                        <li key={subscription.id}>
                          {subscription.stripe_id} · {subscription.status} · {subscription.price ?? "—"}
                          {subscription.ends_at ? ` · ends ${formatDate(subscription.ends_at)}` : ""}
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
                <div>
                  <h3 className="mb-2 font-semibold">Members</h3>
                  <ul className="divide-y divide-border">
                    {data.members.map((member) => (
                      <li key={member.id} className="flex justify-between py-2">
                        <span>
                          {member.name} <span className="text-muted-foreground">{member.email}</span>
                        </span>
                        <Badge>{titleCase(member.role)}</Badge>
                      </li>
                    ))}
                  </ul>
                </div>
              </div>
            )}
          </QueryState>
        </DialogContent>
      </Dialog>

      <Dialog open={suspend !== null} onOpenChange={(open) => !open && setSuspend(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Suspend {suspend?.name}?</DialogTitle>
            <DialogDescription>Members will be unable to make changes in this organization while it is suspended.</DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setSuspend(null)}>
              Cancel
            </Button>
            <Button variant="destructive" disabled={toggle.isPending} onClick={() => suspend && toggle.mutate({ id: suspend.id, suspended: false })}>
              Suspend organization
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </AdminGate>
  );
}

export function AdminAuditLogs() {
  const [actionInput, setActionInput] = useState("");
  const [action, setAction] = useState("");
  const paging = useCursor();
  const logs = useQuery({
    queryKey: ["admin", "audit", action, paging.cursor],
    queryFn: () => api<AuditLog[]>("/admin/audit-logs", { query: { action, cursor: paging.cursor } }),
  });

  return (
    <AdminGate>
      <PageHeader title="Audit logs" description="Who did what, to which record, from which IP address, and when." />
      <form
        role="search"
        className="mb-6 flex flex-col gap-2 sm:flex-row"
        onSubmit={(event) => {
          event.preventDefault();
          setAction(actionInput.trim());
          paging.reset();
        }}
      >
        <label htmlFor="audit-action" className="sr-only">
          Filter by action prefix
        </label>
        <Input id="audit-action" placeholder="Filter by action, for example auth. or admin." value={actionInput} onChange={(event) => setActionInput(event.target.value)} />
        <Button type="submit" variant="outline">
          Filter
        </Button>
      </form>
      <QueryState query={logs} loadingLabel="Loading audit logs…">
        {(result) => (
          <Card>
            <CardContent className="pt-6">
              <AuditTable logs={result.data} />
              <Pagination
                previous={paging.previous}
                next={() => paging.next(result.meta.next_cursor)}
                canPrevious={paging.canPrevious}
                canNext={Boolean(result.meta.next_cursor)}
              />
            </CardContent>
          </Card>
        )}
      </QueryState>
      {logs.error instanceof ApiError && logs.error.status === 403 ? null : null}
    </AdminGate>
  );
}

function PlanEditor({ plan }: { plan: Plan }) {
  const queryClient = useQueryClient();
  const [monthly, setMonthly] = useState(String(plan.prices.monthly / 100));
  const [yearly, setYearly] = useState(String(plan.prices.yearly / 100));
  const [seats, setSeats] = useState(plan.limits.seats === null ? "" : String(plan.limits.seats));
  const [projects, setProjects] = useState(plan.limits.projects === null ? "" : String(plan.limits.projects));
  const [apiKeys, setApiKeys] = useState(plan.limits.api_keys === null ? "" : String(plan.limits.api_keys));
  const [error, setError] = useState<string | null>(null);

  const limit = (value: string) => (value.trim() === "" ? null : Number(value));

  const save = useMutation({
    mutationFn: () =>
      api(`/admin/plans/${plan.key}`, {
        method: "PATCH",
        body: {
          prices: { monthly: Math.round(Number(monthly) * 100), yearly: Math.round(Number(yearly) * 100) },
          limits: { seats: limit(seats), projects: limit(projects), api_keys: limit(apiKeys) },
        },
      }),
    onSuccess: async () => {
      toast.success(`${plan.name} plan updated.`);
      await queryClient.invalidateQueries({ queryKey: ["plans"] });
      await queryClient.invalidateQueries({ queryKey: ["admin", "plans"] });
    },
    onError: (cause) => setError(errorMessage(cause)),
  });

  const fields = [
    { id: "monthly", label: "Monthly price", value: monthly, set: setMonthly },
    { id: "yearly", label: "Yearly price", value: yearly, set: setYearly },
    { id: "seats", label: "Seat limit", value: seats, set: setSeats },
    { id: "projects", label: "Project limit", value: projects, set: setProjects },
    { id: "api-keys", label: "API key limit", value: apiKeys, set: setApiKeys },
  ];

  return (
    <Card>
      <CardHeader>
        <CardTitle>{plan.name}</CardTitle>
        <CardDescription>
          Currently {formatMoney(plan.prices.monthly, plan.currency)} per month. Leave a limit empty for unlimited.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <form
          className="grid gap-3 sm:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault();
            setError(null);
            save.mutate();
          }}
        >
          {fields.map((field) => (
            <div key={field.id} className="space-y-2">
              <Label htmlFor={`${plan.key}-${field.id}`}>{field.label}</Label>
              <Input
                id={`${plan.key}-${field.id}`}
                type="number"
                min={0}
                step={field.id === "monthly" || field.id === "yearly" ? "0.01" : "1"}
                value={field.value}
                placeholder={field.id.endsWith("ly") ? "0" : "Unlimited"}
                onChange={(event) => field.set(event.target.value)}
              />
            </div>
          ))}
          <div className="sm:col-span-2">
            <FormError message={error} />
          </div>
          <div className="sm:col-span-2">
            <Button type="submit" disabled={save.isPending}>
              {save.isPending ? "Saving…" : "Save plan"}
            </Button>
          </div>
        </form>
      </CardContent>
    </Card>
  );
}

export function AdminPlans() {
  const plans = useQuery({
    queryKey: ["admin", "plans"],
    queryFn: async () => (await api<Plan[]>("/admin/plans")).data,
  });

  return (
    <AdminGate>
      <PageHeader title="Plans" description="Prices and limits are stored in the database and served to the pricing page." />
      <QueryState query={plans} loadingLabel="Loading plans…" isEmpty={(items) => items.length === 0} empty={<EmptyState title="No plans" />}>
        {(items) => (
          <div className="grid gap-6 lg:grid-cols-3">
            {items.map((plan) => (
              <PlanEditor key={`${plan.key}-${plan.prices.monthly}-${plan.prices.yearly}`} plan={plan} />
            ))}
          </div>
        )}
      </QueryState>
    </AdminGate>
  );
}
