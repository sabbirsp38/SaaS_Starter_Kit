"use client";

import Link from "next/link";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Bell } from "lucide-react";
import { api } from "@/lib/api/client";
import type { NotificationItem } from "@/lib/api/types";
import { meKey } from "@/lib/hooks";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { formatDate } from "@/lib/utils";

function internalPath(url: string | null): string | null {
  if (!url) return null;
  try {
    const parsed = new URL(url, window.location.origin);
    if (parsed.origin !== window.location.origin) return null;
    return parsed.pathname + parsed.search;
  } catch {
    return null;
  }
}

export function NotificationsMenu() {
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: ["notifications"],
    queryFn: async () => {
      const result = await api<NotificationItem[]>("/notifications", { query: { per_page: 10 } });
      return { items: result.data, unread: Number(result.meta.unread ?? 0) };
    },
    refetchInterval: 60_000,
  });

  const refresh = () => {
    void queryClient.invalidateQueries({ queryKey: ["notifications"] });
    void queryClient.invalidateQueries({ queryKey: meKey });
  };

  const markRead = useMutation({
    mutationFn: (id: string) => api(`/notifications/${id}/read`, { method: "POST" }),
    onSuccess: refresh,
  });
  const markAll = useMutation({
    mutationFn: () => api("/notifications/read-all", { method: "POST" }),
    onSuccess: refresh,
  });

  const unread = query.data?.unread ?? 0;

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size="icon" className="relative" aria-label={unread > 0 ? `Notifications, ${unread} unread` : "Notifications"}>
          <Bell aria-hidden="true" />
          {unread > 0 ? (
            <span className="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] font-semibold text-destructive-foreground">
              {unread > 9 ? "9+" : unread}
            </span>
          ) : null}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-80 max-w-[calc(100vw-2rem)]">
        <div className="flex items-center justify-between">
          <DropdownMenuLabel>Notifications</DropdownMenuLabel>
          {unread > 0 ? (
            <Button variant="link" size="sm" onClick={() => markAll.mutate()} disabled={markAll.isPending}>
              Mark all read
            </Button>
          ) : null}
        </div>
        <DropdownMenuSeparator />
        {query.isPending ? <p className="px-2 py-4 text-sm text-muted-foreground">Loading notifications…</p> : null}
        {query.isError ? <p className="px-2 py-4 text-sm text-destructive">Notifications could not be loaded.</p> : null}
        {query.data && query.data.items.length === 0 ? (
          <p className="px-2 py-6 text-center text-sm text-muted-foreground">You have no notifications.</p>
        ) : null}
        <div className="max-h-96 overflow-y-auto">
          {query.data?.items.map((item) => {
            const href = internalPath(item.url);
            const content = (
              <div className="min-w-0">
                <p className={item.read_at ? "text-sm" : "text-sm font-semibold"}>{item.title}</p>
                <p className="line-clamp-2 text-xs text-muted-foreground">{item.message}</p>
                <p className="mt-1 text-xs text-muted-foreground">{formatDate(item.created_at)}</p>
              </div>
            );
            return (
              <DropdownMenuItem
                key={item.id}
                className={item.read_at ? "" : "bg-muted/60"}
                onSelect={() => {
                  if (!item.read_at) markRead.mutate(item.id);
                }}
                asChild={Boolean(href)}
              >
                {href ? <Link href={href}>{content}</Link> : content}
              </DropdownMenuItem>
            );
          })}
        </div>
        <DropdownMenuSeparator />
        <DropdownMenuItem asChild>
          <Link href="/account/notifications">Notification settings</Link>
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
