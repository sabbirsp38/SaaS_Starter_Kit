"use client";

import Link from "next/link";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { toast } from "sonner";
import { api, errorMessage } from "@/lib/api/client";
import type { NotificationItem, NotificationPreferences } from "@/lib/api/types";
import { meKey } from "@/lib/hooks";
import { EmptyState, PageHeader, QueryState } from "@/components/states";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Switch } from "@/components/ui/switch";
import { formatDate } from "@/lib/utils";

const options: { key: keyof NotificationPreferences; label: string; description: string }[] = [
  { key: "email_invitations", label: "Invitations by email", description: "Emails about organization invitations." },
  { key: "email_billing", label: "Billing by email", description: "Emails about subscriptions and payments." },
  { key: "email_security", label: "Security by email", description: "Emails about password changes and account security." },
  { key: "email_projects", label: "Projects by email", description: "Emails about changes to projects." },
  { key: "in_app", label: "In-app notifications", description: "Show notifications in the notification menu." },
];

function internalPath(url: string | null) {
  if (!url) return null;
  try {
    const parsed = new URL(url, window.location.origin);
    return parsed.origin === window.location.origin ? parsed.pathname + parsed.search : null;
  } catch {
    return null;
  }
}

export function NotificationsPage() {
  const queryClient = useQueryClient();
  const preferences = useQuery({
    queryKey: ["notification-preferences"],
    queryFn: async () => (await api<NotificationPreferences>("/me/notification-preferences")).data,
  });

  const list = useQuery({
    queryKey: ["notifications", "all"],
    queryFn: async () => (await api<NotificationItem[]>("/notifications", { query: { per_page: 50 } })).data,
  });

  const update = useMutation({
    mutationFn: async (values: Partial<NotificationPreferences>) =>
      (await api<NotificationPreferences>("/me/notification-preferences", { method: "PATCH", body: values })).data,
    onSuccess: (data) => {
      queryClient.setQueryData(["notification-preferences"], data);
      toast.success("Notification preferences saved.");
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  const markRead = useMutation({
    mutationFn: (id: string) => api(`/notifications/${id}/read`, { method: "POST" }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ["notifications"] });
      await queryClient.invalidateQueries({ queryKey: meKey });
    },
  });

  return (
    <>
      <PageHeader title="Notifications" description="Choose which notifications you receive and review recent ones." />
      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Preferences</CardTitle>
            <CardDescription>Changes are saved immediately.</CardDescription>
          </CardHeader>
          <CardContent>
            <QueryState query={preferences} loadingLabel="Loading preferences…">
              {(data) => (
                <ul className="divide-y divide-border">
                  {options.map((option) => (
                    <li key={option.key} className="flex items-center justify-between gap-4 py-4">
                      <div>
                        <label htmlFor={`pref-${option.key}`} className="font-medium">
                          {option.label}
                        </label>
                        <p className="text-sm text-muted-foreground">{option.description}</p>
                      </div>
                      <Switch
                        id={`pref-${option.key}`}
                        checked={Boolean(data[option.key])}
                        disabled={update.isPending}
                        onCheckedChange={(checked) => update.mutate({ [option.key]: checked })}
                      />
                    </li>
                  ))}
                </ul>
              )}
            </QueryState>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Recent notifications</CardTitle>
          </CardHeader>
          <CardContent>
            <QueryState
              query={list}
              loadingLabel="Loading notifications…"
              isEmpty={(items) => items.length === 0}
              empty={<EmptyState title="No notifications" description="Notifications about your account and organizations appear here." />}
            >
              {(items) => (
                <ul className="divide-y divide-border">
                  {items.map((item) => {
                    const href = internalPath(item.url);
                    return (
                      <li key={item.id} className="flex items-start justify-between gap-3 py-3">
                        <div className="min-w-0">
                          <p className={item.read_at ? "font-medium text-muted-foreground" : "font-semibold"}>
                            {href ? (
                              <Link href={href} className="hover:underline">
                                {item.title}
                              </Link>
                            ) : (
                              item.title
                            )}
                          </p>
                          <p className="text-sm text-muted-foreground">{item.message}</p>
                          <p className="mt-1 text-xs text-muted-foreground">{formatDate(item.created_at)}</p>
                        </div>
                        {!item.read_at ? (
                          <Button size="sm" variant="outline" onClick={() => markRead.mutate(item.id)}>
                            Mark read
                          </Button>
                        ) : null}
                      </li>
                    );
                  })}
                </ul>
              )}
            </QueryState>
          </CardContent>
        </Card>
      </div>
    </>
  );
}
