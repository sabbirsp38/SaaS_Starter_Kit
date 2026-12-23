"use client";

import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useForm, useWatch } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { toast } from "sonner";
import { Copy, Plus } from "lucide-react";
import { api, ApiError, errorMessage } from "@/lib/api/client";
import type { ApiKey } from "@/lib/api/types";
import { can, useMe } from "@/lib/hooks";
import { EmptyState, FieldError, FormError, PageHeader, QueryState } from "@/components/states";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Checkbox } from "@/components/ui/switch";
import { formatDate } from "@/lib/utils";
import { applyServerErrors } from "@/features/auth/auth-helpers";

const scopes = [
  { value: "projects:read", label: "Read projects" },
  { value: "projects:write", label: "Create and update projects" },
] as const;

const schema = z.object({
  name: z.string().trim().min(1, "Enter a name for this key.").max(100),
  scopes: z.array(z.string()).min(1, "Choose at least one scope."),
});

export function ApiKeysPage({ org }: { org: string }) {
  const me = useMe();
  const queryClient = useQueryClient();
  const allowed = can(me.data, org, "api_keys.manage");
  const [createOpen, setCreateOpen] = useState(false);
  const [createdKey, setCreatedKey] = useState<string | null>(null);
  const [revoke, setRevoke] = useState<ApiKey | null>(null);
  const [formError, setFormError] = useState<string | null>(null);

  const keys = useQuery({
    queryKey: ["api-keys", org],
    queryFn: async () => (await api<ApiKey[]>(`/organizations/${org}/api-keys`, { query: { per_page: 100 } })).data,
    enabled: allowed,
  });

  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { name: "", scopes: ["projects:read"] },
  });

  const create = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      const result = await api<ApiKey>(`/organizations/${org}/api-keys`, { method: "POST", body: values });
      setCreateOpen(false);
      setCreatedKey(result.data.key ?? null);
      form.reset({ name: "", scopes: ["projects:read"] });
      await queryClient.invalidateQueries({ queryKey: ["api-keys", org] });
    } catch (error) {
      if (error instanceof ApiError && error.code === "plan_limit") {
        setFormError(`${error.message} Upgrade your plan to create more API keys.`);
        return;
      }
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  const revokeKey = useMutation({
    mutationFn: (id: string) => api(`/organizations/${org}/api-keys/${id}`, { method: "DELETE" }),
    onSuccess: async () => {
      setRevoke(null);
      toast.success("API key revoked.");
      await queryClient.invalidateQueries({ queryKey: ["api-keys", org] });
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  const selectedScopes = useWatch({ control: form.control, name: "scopes" });

  if (me.isPending) return null;

  if (!allowed) {
    return (
      <>
        <PageHeader title="API keys" />
        <EmptyState title="API keys are managed by owners and admins" />
      </>
    );
  }

  return (
    <>
      <PageHeader
        title="API keys"
        description="Keys let external tools access this organization's projects. Each key is shown only once."
        actions={
          <Button onClick={() => setCreateOpen(true)}>
            <Plus aria-hidden="true" />
            Create API key
          </Button>
        }
      />

      <QueryState
        query={keys}
        loadingLabel="Loading API keys…"
        isEmpty={(items) => items.length === 0}
        empty={
          <EmptyState
            title="No API keys"
            description="Create a key to access the projects API from another application."
            action={<Button onClick={() => setCreateOpen(true)}>Create API key</Button>}
          />
        }
      >
        {(items) => (
          <Card>
            <CardContent className="p-0">
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <caption className="sr-only">API keys</caption>
                  <thead className="border-b border-border bg-muted/50 text-muted-foreground">
                    <tr>
                      <th scope="col" className="px-4 py-3 font-medium">Name</th>
                      <th scope="col" className="px-4 py-3 font-medium">Key</th>
                      <th scope="col" className="px-4 py-3 font-medium">Scopes</th>
                      <th scope="col" className="hidden px-4 py-3 font-medium md:table-cell">Last used</th>
                      <th scope="col" className="px-4 py-3 font-medium">Status</th>
                      <th scope="col" className="px-4 py-3 text-right font-medium">
                        <span className="sr-only">Actions</span>
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {items.map((key) => (
                      <tr key={key.id}>
                        <td className="px-4 py-3 font-medium">{key.name}</td>
                        <td className="px-4 py-3 font-mono text-xs">{key.prefix}…</td>
                        <td className="px-4 py-3">
                          <div className="flex flex-wrap gap-1">
                            {key.scopes.map((scope) => (
                              <Badge key={scope} variant="outline">
                                {scope}
                              </Badge>
                            ))}
                          </div>
                        </td>
                        <td className="hidden px-4 py-3 md:table-cell">{key.last_used_at ? formatDate(key.last_used_at) : "Never"}</td>
                        <td className="px-4 py-3">
                          <Badge variant={key.revoked_at ? "destructive" : "success"}>{key.revoked_at ? "Revoked" : "Active"}</Badge>
                        </td>
                        <td className="px-4 py-3 text-right">
                          {!key.revoked_at ? (
                            <Button size="sm" variant="destructive" onClick={() => setRevoke(key)}>
                              Revoke
                            </Button>
                          ) : null}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </CardContent>
          </Card>
        )}
      </QueryState>

      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Create API key</DialogTitle>
            <DialogDescription>Choose the permissions this key should have.</DialogDescription>
          </DialogHeader>
          <form onSubmit={create} className="space-y-4" noValidate>
            <FormError message={formError} />
            <div className="space-y-2">
              <Label htmlFor="key-name">Name</Label>
              <Input id="key-name" placeholder="Continuous integration" aria-invalid={Boolean(form.formState.errors.name)} {...form.register("name")} />
              <FieldError id="key-name-error" message={form.formState.errors.name?.message} />
            </div>
            <fieldset className="space-y-2">
              <legend className="text-sm font-medium">Scopes</legend>
              {scopes.map((scope) => (
                <div key={scope.value} className="flex items-center gap-2">
                  <Checkbox
                    id={`scope-${scope.value}`}
                    checked={selectedScopes.includes(scope.value)}
                    onCheckedChange={(checked) => {
                      const next = checked === true ? [...selectedScopes, scope.value] : selectedScopes.filter((value) => value !== scope.value);
                      form.setValue("scopes", next, { shouldValidate: true });
                    }}
                  />
                  <Label htmlFor={`scope-${scope.value}`} className="font-normal">
                    {scope.label} <span className="font-mono text-xs text-muted-foreground">({scope.value})</span>
                  </Label>
                </div>
              ))}
              <FieldError id="scope-error" message={form.formState.errors.scopes?.message} />
            </fieldset>
            <DialogFooter>
              <Button variant="outline" onClick={() => setCreateOpen(false)}>
                Cancel
              </Button>
              <Button type="submit" disabled={form.formState.isSubmitting}>
                {form.formState.isSubmitting ? "Creating…" : "Create key"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={createdKey !== null} onOpenChange={(open) => !open && setCreatedKey(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Copy your API key</DialogTitle>
            <DialogDescription>Copy this key now. It will not be shown again.</DialogDescription>
          </DialogHeader>
          <div className="flex items-center gap-2">
            <code className="min-w-0 flex-1 break-all rounded-md bg-muted px-3 py-2 font-mono text-sm">{createdKey}</code>
            <Button
              variant="outline"
              size="icon"
              aria-label="Copy API key"
              onClick={async () => {
                if (!createdKey) return;
                await navigator.clipboard.writeText(createdKey);
                toast.success("Copied to clipboard.");
              }}
            >
              <Copy aria-hidden="true" />
            </Button>
          </div>
          <DialogFooter>
            <Button onClick={() => setCreatedKey(null)}>Done</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={revoke !== null} onOpenChange={(open) => !open && setRevoke(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Revoke {revoke?.name}?</DialogTitle>
            <DialogDescription>Requests that use this key will be rejected immediately.</DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setRevoke(null)}>
              Cancel
            </Button>
            <Button variant="destructive" disabled={revokeKey.isPending} onClick={() => revoke && revokeKey.mutate(revoke.id)}>
              {revokeKey.isPending ? "Revoking…" : "Revoke"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
