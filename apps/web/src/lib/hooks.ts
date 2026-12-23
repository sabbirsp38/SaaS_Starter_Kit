"use client";

import { useQuery } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useEffect } from "react";
import { api, ApiError } from "@/lib/api/client";
import type { Me } from "@/lib/api/types";

export const meKey = ["me"] as const;

export function useMe() {
  return useQuery({
    queryKey: meKey,
    queryFn: async () => (await api<Me>("/me")).data,
    retry: false,
  });
}

export function useRequireAuth() {
  const query = useMe();
  const router = useRouter();

  useEffect(() => {
    if (query.error instanceof ApiError && query.error.status === 401) {
      const next = typeof window !== "undefined" ? window.location.pathname + window.location.search : "/";
      router.replace(`/login?next=${encodeURIComponent(next)}`);
    }
  }, [query.error, router]);

  return query;
}

export function can(me: Me | undefined, org: string, permission: string): boolean {
  return Boolean(me?.permissions[org]?.includes(permission));
}
