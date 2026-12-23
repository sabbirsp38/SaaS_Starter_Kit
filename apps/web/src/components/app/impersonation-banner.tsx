"use client";

import { useRouter } from "next/navigation";
import { useQueryClient } from "@tanstack/react-query";
import { useMutation } from "@tanstack/react-query";
import { toast } from "sonner";
import { api, errorMessage } from "@/lib/api/client";
import type { Me } from "@/lib/api/types";
import { Button } from "@/components/ui/button";

export function ImpersonationBanner({ me }: { me: Me }) {
  const router = useRouter();
  const queryClient = useQueryClient();
  const stop = useMutation({
    mutationFn: async () => (await api<{ redirect: string }>("/impersonation/stop", { method: "POST" })).data,
    onSuccess: (data) => {
      queryClient.clear();
      router.push(data.redirect || "/admin/users");
      router.refresh();
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  if (!me.impersonation.active) return null;

  return (
    <div role="status" className="flex flex-col items-center justify-center gap-2 bg-amber-400 px-4 py-2 text-center text-sm font-medium text-amber-950 sm:flex-row">
      <span>
        You are impersonating {me.user.name} ({me.user.email}) as {me.impersonation.impersonator.name}. Actions are recorded in the audit log.
      </span>
      <Button size="sm" variant="outline" className="border-amber-950 bg-transparent text-amber-950 hover:bg-amber-300" onClick={() => stop.mutate()} disabled={stop.isPending}>
        {stop.isPending ? "Stopping…" : "Stop impersonating"}
      </Button>
    </div>
  );
}
