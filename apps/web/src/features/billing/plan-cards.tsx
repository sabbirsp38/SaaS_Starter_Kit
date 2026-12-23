"use client";

import { useState } from "react";
import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { Check } from "lucide-react";
import { api } from "@/lib/api/client";
import type { Plan } from "@/lib/api/types";
import { QueryState } from "@/components/states";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from "@/components/ui/card";
import { cn, formatMoney, titleCase } from "@/lib/utils";

export type Interval = "monthly" | "yearly";

export function usePlans() {
  return useQuery({
    queryKey: ["plans"],
    queryFn: async () => (await api<Plan[]>("/plans")).data,
  });
}

function limitLabel(value: number | null, noun: string) {
  return value === null ? `Unlimited ${noun}` : `${value} ${noun}`;
}

export function PlanCards({
  currentPlan,
  currentInterval,
  onChoose,
  pending,
  actionLabel,
}: {
  currentPlan?: string;
  currentInterval?: string | null;
  onChoose?: (plan: Plan, interval: Interval) => void;
  pending?: boolean;
  actionLabel?: (plan: Plan, interval: Interval) => string;
}) {
  const plans = usePlans();
  const [interval, setInterval] = useState<Interval>("monthly");

  return (
    <div>
      <div className="mb-8 flex justify-center">
        <div role="group" aria-label="Billing interval" className="inline-flex rounded-lg border border-border bg-card p-1">
          {(["monthly", "yearly"] as const).map((option) => (
            <Button
              key={option}
              size="sm"
              variant={interval === option ? "default" : "ghost"}
              aria-pressed={interval === option}
              onClick={() => setInterval(option)}
            >
              {option === "monthly" ? "Monthly" : "Yearly"}
            </Button>
          ))}
        </div>
      </div>

      <QueryState query={plans} loadingLabel="Loading plans…" isEmpty={(data) => data.length === 0} empty={<p className="text-center text-muted-foreground">No plans are available.</p>}>
        {(items) => (
          <div className="grid gap-6 md:grid-cols-3">
            {items.map((plan) => {
              const isCurrent = currentPlan === plan.key && (plan.key === "free" || currentInterval === interval);
              const price = plan.prices[interval] ?? 0;
              return (
                <Card key={plan.key} className={cn("flex flex-col", plan.key === "pro" && "border-primary")}>
                  <CardHeader>
                    <div className="flex items-center justify-between gap-2">
                      <CardTitle>{plan.name}</CardTitle>
                      {isCurrent ? <Badge>Current plan</Badge> : plan.key === "pro" ? <Badge variant="outline">Popular</Badge> : null}
                    </div>
                    <CardDescription>{plan.description}</CardDescription>
                    <p className="pt-3">
                      <span className="text-3xl font-bold">{formatMoney(interval === "yearly" ? Math.round(price / 12) : price, plan.currency)}</span>
                      <span className="text-sm text-muted-foreground"> / month</span>
                    </p>
                    {interval === "yearly" && price > 0 ? (
                      <p className="text-xs text-muted-foreground">{formatMoney(price, plan.currency)} billed yearly</p>
                    ) : null}
                  </CardHeader>
                  <CardContent className="flex-1">
                    <ul className="space-y-2 text-sm">
                      {[
                        limitLabel(plan.limits.seats, "seats"),
                        limitLabel(plan.limits.projects, "projects"),
                        limitLabel(plan.limits.api_keys, "API keys"),
                        ...plan.features.map((feature) => titleCase(feature)),
                      ].map((item) => (
                        <li key={item} className="flex items-center gap-2">
                          <Check className="h-4 w-4 text-success" aria-hidden="true" />
                          {item}
                        </li>
                      ))}
                    </ul>
                  </CardContent>
                  <CardFooter>
                    {onChoose ? (
                      <Button
                        className="w-full"
                        variant={plan.key === "pro" ? "default" : "outline"}
                        disabled={pending || isCurrent}
                        onClick={() => onChoose(plan, interval)}
                      >
                        {isCurrent ? "Current plan" : (actionLabel?.(plan, interval) ?? `Choose ${plan.name}`)}
                      </Button>
                    ) : (
                      <Link
                        href={plan.key === "free" ? "/register" : `/register?plan=${plan.key}&interval=${interval}`}
                        className={cn(buttonVariants({ variant: plan.key === "pro" ? "default" : "outline" }), "w-full")}
                      >
                        {plan.key === "free" ? "Start for free" : `Choose ${plan.name}`}
                      </Link>
                    )}
                  </CardFooter>
                </Card>
              );
            })}
          </div>
        )}
      </QueryState>
    </div>
  );
}
