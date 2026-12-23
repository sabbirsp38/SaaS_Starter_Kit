"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { api } from "@/lib/api/client";
import type { Dashboard as DashboardData } from "@/lib/api/types";
import { EmptyState, PageHeader, QueryState, Skeleton } from "@/components/states";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { buttonVariants } from "@/components/ui/button";
import { cn, formatDate, titleCase } from "@/lib/utils";

function statusVariant(status: string) {
  if (status === "active") return "success" as const;
  if (status === "completed") return "default" as const;
  return "secondary" as const;
}

export function Dashboard({ org }: { org: string }) {
  const query = useQuery({
    queryKey: ["dashboard", org],
    queryFn: async () => (await api<DashboardData>(`/organizations/${org}/dashboard`)).data,
  });

  if (query.isPending) {
    return (
      <div role="status" aria-label="Loading dashboard" className="space-y-6">
        <Skeleton className="h-8 w-56" />
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {[0, 1, 2, 3].map((item) => (
            <Skeleton key={item} className="h-28" />
          ))}
        </div>
        <Skeleton className="h-64" />
      </div>
    );
  }

  return (
    <>
      <PageHeader
        title={query.data ? query.data.organization.name : "Dashboard"}
        description="An overview of your organization."
        actions={
          <Link href={`/${org}/projects`} className={cn(buttonVariants())}>
            View projects
          </Link>
        }
      />
      <QueryState query={query}>
        {(data) => {
          const stats = [
            { label: "Members", value: data.stats.members },
            { label: "Projects", value: data.stats.projects },
            { label: "Active projects", value: data.stats.active_projects },
            { label: "Pending invitations", value: data.stats.pending_invitations },
          ];
          const seatLimit = data.plan.limits.seats;
          return (
            <div className="space-y-6">
              <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {stats.map((stat) => (
                  <Card key={stat.label}>
                    <CardHeader className="pb-2">
                      <CardDescription>{stat.label}</CardDescription>
                      <p className="text-3xl font-semibold">{stat.value}</p>
                    </CardHeader>
                  </Card>
                ))}
              </div>

              <Card>
                <CardHeader>
                  <CardTitle>Plan usage</CardTitle>
                  <CardDescription>
                    {data.plan.name} plan. Seats used: {data.plan.seats_used}
                    {seatLimit === null ? " of unlimited" : ` of ${seatLimit}`}.
                  </CardDescription>
                </CardHeader>
                {seatLimit !== null ? (
                  <CardContent>
                    <div
                      role="progressbar"
                      aria-label="Seats used"
                      aria-valuemin={0}
                      aria-valuemax={seatLimit}
                      aria-valuenow={Math.min(data.plan.seats_used, seatLimit)}
                      className="h-2 overflow-hidden rounded-full bg-muted"
                    >
                      <div className="h-full bg-primary" style={{ width: `${Math.min(100, (data.plan.seats_used / Math.max(seatLimit, 1)) * 100)}%` }} />
                    </div>
                  </CardContent>
                ) : null}
              </Card>

              <div className="grid gap-6 lg:grid-cols-2">
                <Card>
                  <CardHeader>
                    <CardTitle>Recent projects</CardTitle>
                  </CardHeader>
                  <CardContent>
                    {data.recent_projects.length === 0 ? (
                      <EmptyState
                        title="No projects yet"
                        description="Create a project to start organizing work."
                        action={
                          <Link href={`/${org}/projects`} className={cn(buttonVariants({ variant: "outline", size: "sm" }))}>
                            Go to projects
                          </Link>
                        }
                      />
                    ) : (
                      <ul className="divide-y divide-border">
                        {data.recent_projects.map((project) => (
                          <li key={project.id} className="flex items-center justify-between gap-3 py-3">
                            <div className="min-w-0">
                              <Link href={`/${org}/projects/${project.id}`} className="font-medium hover:underline">
                                {project.name}
                              </Link>
                              <p className="truncate text-sm text-muted-foreground">{project.description || "No description"}</p>
                            </div>
                            <Badge variant={statusVariant(project.status)}>{titleCase(project.status)}</Badge>
                          </li>
                        ))}
                      </ul>
                    )}
                  </CardContent>
                </Card>

                <Card>
                  <CardHeader>
                    <CardTitle>Recent activity</CardTitle>
                  </CardHeader>
                  <CardContent>
                    {data.recent_activity.length === 0 ? (
                      <EmptyState title="No activity yet" description="Actions in this organization will appear here." />
                    ) : (
                      <ul className="divide-y divide-border">
                        {data.recent_activity.map((item) => (
                          <li key={item.id} className="py-3 text-sm">
                            <p className="font-medium">{titleCase(item.action)}</p>
                            <p className="text-muted-foreground">
                              {item.actor ?? "System"} · {formatDate(item.created_at)}
                            </p>
                          </li>
                        ))}
                      </ul>
                    )}
                  </CardContent>
                </Card>
              </div>
            </div>
          );
        }}
      </QueryState>
    </>
  );
}
