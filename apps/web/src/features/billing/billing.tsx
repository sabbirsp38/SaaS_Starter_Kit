"use client";

import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { api, errorMessage } from "@/lib/api/client";
import type { Billing as BillingData, Invoice, Plan } from "@/lib/api/types";
import { can, useMe } from "@/lib/hooks";
import { EmptyState, ErrorState, FormError, LoadingState, PageHeader, QueryState } from "@/components/states";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { cn, formatDate, formatMoney, titleCase } from "@/lib/utils";
import { PlanCards, type Interval } from "./plan-cards";

function Usage({ label, used, limit }: { label: string; used: number; limit: number | null }) {
  const percent = limit === null ? 0 : Math.min(100, (used / Math.max(limit, 1)) * 100);
  return (
    <div className="space-y-2">
      <div className="flex justify-between text-sm">
        <span>{label}</span>
        <span className="text-muted-foreground">
          {used} / {limit === null ? "Unlimited" : limit}
        </span>
      </div>
      {limit !== null ? (
        <div role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={limit} aria-valuenow={Math.min(used, limit)} className="h-2 overflow-hidden rounded-full bg-muted">
          <div className={cn("h-full", used >= limit ? "bg-destructive" : "bg-primary")} style={{ width: `${percent}%` }} />
        </div>
      ) : null}
    </div>
  );
}

export function BillingPage({ org }: { org: string }) {
  const me = useMe();
  const params = useSearchParams();
  const queryClient = useQueryClient();
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [cancelOpen, setCancelOpen] = useState(false);
  const allowed = can(me.data, org, "billing.view");

  const billing = useQuery({
    queryKey: ["billing", org],
    queryFn: async () => (await api<BillingData>(`/organizations/${org}/billing`)).data,
    enabled: allowed,
  });

  const invoices = useQuery({
    queryKey: ["invoices", org],
    queryFn: async () => (await api<Invoice[]>(`/organizations/${org}/billing/invoices`)).data,
    enabled: allowed,
  });

  const refresh = async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["billing", org] }),
      queryClient.invalidateQueries({ queryKey: ["invoices", org] }),
      queryClient.invalidateQueries({ queryKey: ["me"] }),
      queryClient.invalidateQueries({ queryKey: ["dashboard", org] }),
    ]);
  };

  const action = useMutation({
    mutationFn: async ({ path, body }: { path: string; body?: unknown }) =>
      (await api<{ url?: string; message?: string }>(`/organizations/${org}/billing/${path}`, { method: "POST", body })).data,
    onSuccess: async (data) => {
      if (data.url) {
        window.location.assign(data.url);
        return;
      }
      setMessage(data.message ?? "Request submitted.");
      await refresh();
    },
    onError: (cause) => setError(errorMessage(cause)),
  });

  async function choose(plan: Plan, interval: Interval) {
    setError(null);
    setMessage(null);
    const current = billing.data;
    if (!current) return;
    if (current.plan.key === "free") {
      if (plan.key === "free") return;
      action.mutate({ path: "checkout", body: { plan: plan.key, interval } });
      return;
    }
    if (plan.key === "free") {
      setCancelOpen(true);
      return;
    }
    action.mutate({ path: "change", body: { plan: plan.key, interval } });
  }

  if (me.isPending) return <LoadingState />;

  if (!allowed) {
    return (
      <>
        <PageHeader title="Billing" />
        <EmptyState title="Billing is available to the organization owner" description="Ask the owner of this organization to manage the subscription." />
      </>
    );
  }

  const checkoutNotice =
    params.get("checkout") === "success"
      ? "Checkout completed. Your plan updates once the payment provider confirms the subscription."
      : params.get("checkout") === "cancelled"
        ? "Checkout was cancelled. Your plan has not changed."
        : params.get("portal")
          ? "Local billing uses a simulated payment provider. Manage plan changes from the options on this page."
          : null;

  return (
    <>
      <PageHeader title="Billing" description="Manage the subscription, usage and invoices for this organization." />
      {checkoutNotice ? (
        <p role="status" className="mb-6 rounded-md border border-border bg-muted px-4 py-3 text-sm">
          {checkoutNotice}
        </p>
      ) : null}

      <QueryState query={billing} loadingLabel="Loading billing…">
        {(data) => (
          <div className="space-y-6">
            <div className="grid gap-6 lg:grid-cols-2">
              <Card>
                <CardHeader>
                  <div className="flex items-center justify-between gap-2">
                    <CardTitle>Current plan: {data.plan.name}</CardTitle>
                    {data.status ? <Badge variant={data.status === "active" ? "success" : "warning"}>{titleCase(data.status)}</Badge> : null}
                  </div>
                  <CardDescription>
                    {data.interval ? `${titleCase(data.interval)} billing.` : "No paid subscription."}
                    {data.current_period_ends_at ? ` Current period ends ${formatDate(data.current_period_ends_at)}.` : ""}
                  </CardDescription>
                </CardHeader>
                <CardContent className="space-y-3">
                  {data.provider === "fake" ? (
                    <p className="text-sm text-muted-foreground">
                      Payments use the local simulated provider because Stripe keys are not configured.
                    </p>
                  ) : null}
                  {data.cancel_at ? (
                    <p className="rounded-md bg-muted px-3 py-2 text-sm">
                      The subscription is scheduled to end on {formatDate(data.cancel_at)}.
                    </p>
                  ) : null}
                  {data.pending_change ? (
                    <p className="rounded-md bg-muted px-3 py-2 text-sm">
                      A change to {titleCase(data.pending_change.plan_key)}
                      {data.pending_change.interval ? ` (${data.pending_change.interval})` : ""} takes effect on {formatDate(data.pending_change.effective_at)}.
                    </p>
                  ) : null}
                  {data.payment_method ? (
                    <p className="text-sm text-muted-foreground">
                      Payment method: {titleCase(data.payment_method.type)} ending in {data.payment_method.last_four}
                    </p>
                  ) : null}
                  {message ? (
                    <p role="status" className="text-sm">
                      {message}
                    </p>
                  ) : null}
                  <FormError message={error} />
                  <div className="flex flex-wrap gap-2">
                    {data.plan.key !== "free" ? (
                      <Button variant="outline" disabled={action.isPending} onClick={() => action.mutate({ path: "portal" })}>
                        Customer portal
                      </Button>
                    ) : null}
                    {data.plan.key !== "free" && !data.cancel_at ? (
                      <Button variant="destructive" disabled={action.isPending} onClick={() => setCancelOpen(true)}>
                        Cancel subscription
                      </Button>
                    ) : null}
                    {data.cancel_at ? (
                      <Button disabled={action.isPending} onClick={() => action.mutate({ path: "resume" })}>
                        Resume subscription
                      </Button>
                    ) : null}
                  </div>
                </CardContent>
              </Card>

              <Card>
                <CardHeader>
                  <CardTitle>Usage</CardTitle>
                  <CardDescription>Limits come from your plan and are enforced by the server.</CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                  <Usage label="Seats" used={data.usage.seats} limit={data.plan.limits.seats} />
                  <Usage label="Projects" used={data.usage.projects} limit={data.plan.limits.projects} />
                  <Usage label="API keys" used={data.usage.api_keys} limit={data.plan.limits.api_keys} />
                </CardContent>
              </Card>
            </div>

            <section aria-labelledby="change-plan">
              <h2 id="change-plan" className="mb-2 text-xl font-semibold">
                Change plan
              </h2>
              <p className="mb-6 text-sm text-muted-foreground">Upgrades apply after payment confirmation. Downgrades apply at the end of the current billing period.</p>
              <PlanCards
                currentPlan={data.plan.key}
                currentInterval={data.interval}
                pending={action.isPending}
                onChoose={(plan, interval) => void choose(plan, interval)}
                actionLabel={(plan) => (plan.key === "free" ? "Downgrade to Free" : `Switch to ${plan.name}`)}
              />
            </section>

            <Card>
              <CardHeader>
                <CardTitle>Invoices</CardTitle>
              </CardHeader>
              <CardContent>
                {invoices.isPending ? <LoadingState label="Loading invoices…" /> : null}
                {invoices.isError ? <ErrorState error={invoices.error} onRetry={() => void invoices.refetch()} /> : null}
                {invoices.data && invoices.data.length === 0 ? <EmptyState title="No invoices yet" description="Invoices appear here after a payment." /> : null}
                {invoices.data && invoices.data.length > 0 ? (
                  <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                      <caption className="sr-only">Invoices</caption>
                      <thead className="border-b border-border text-muted-foreground">
                        <tr>
                          <th scope="col" className="py-3 pr-4 font-medium">Invoice</th>
                          <th scope="col" className="py-3 pr-4 font-medium">Date</th>
                          <th scope="col" className="py-3 pr-4 font-medium">Amount</th>
                          <th scope="col" className="py-3 pr-4 font-medium">Status</th>
                          <th scope="col" className="py-3 font-medium">
                            <span className="sr-only">Link</span>
                          </th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {invoices.data.map((invoice) => (
                          <tr key={invoice.id}>
                            <td className="py-3 pr-4">{invoice.number ?? invoice.id}</td>
                            <td className="py-3 pr-4">{formatDate(invoice.issued_at)}</td>
                            <td className="py-3 pr-4">{formatMoney(invoice.amount_paid, invoice.currency)}</td>
                            <td className="py-3 pr-4">
                              <Badge variant={invoice.status === "paid" ? "success" : "secondary"}>{titleCase(invoice.status)}</Badge>
                            </td>
                            <td className="py-3">
                              {invoice.hosted_invoice_url ? (
                                <a href={invoice.hosted_invoice_url} target="_blank" rel="noreferrer" className="text-primary hover:underline">
                                  View
                                </a>
                              ) : null}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                ) : null}
              </CardContent>
            </Card>
          </div>
        )}
      </QueryState>

      <Dialog open={cancelOpen} onOpenChange={setCancelOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Cancel subscription?</DialogTitle>
            <DialogDescription>The subscription stays active until the end of the current billing period, then the organization moves to the Free plan.</DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setCancelOpen(false)}>
              Keep subscription
            </Button>
            <Button
              variant="destructive"
              disabled={action.isPending}
              onClick={() => {
                setCancelOpen(false);
                action.mutate({ path: "cancel" });
              }}
            >
              Cancel subscription
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
