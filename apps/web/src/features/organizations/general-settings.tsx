"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { toast } from "sonner";
import { api, errorMessage } from "@/lib/api/client";
import type { Organization } from "@/lib/api/types";
import { can, meKey, useMe } from "@/lib/hooks";
import { FieldError, FormError, PageHeader, QueryState } from "@/components/states";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { applyServerErrors } from "@/features/auth/auth-helpers";

const schema = z.object({
  name: z.string().trim().min(1, "Enter an organization name.").max(255),
  slug: z
    .string()
    .trim()
    .min(2, "Slug must be at least 2 characters.")
    .max(60)
    .regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, "Use lowercase letters, numbers and single hyphens."),
});

export function slugify(value: string) {
  return value
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
}

function OrganizationForm({ organization }: { organization: Organization }) {
  const router = useRouter();
  const queryClient = useQueryClient();
  const me = useMe();
  const editable = can(me.data, organization.slug, "organization.update");
  const [formError, setFormError] = useState<string | null>(null);
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { name: organization.name, slug: organization.slug },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      const result = await api<Organization>(`/organizations/${organization.slug}`, { method: "PATCH", body: values });
      await queryClient.invalidateQueries({ queryKey: meKey });
      toast.success("Organization updated.");
      if (result.data.slug !== organization.slug) {
        router.replace(`/${result.data.slug}/settings/general`);
      } else {
        await queryClient.invalidateQueries({ queryKey: ["organization", organization.slug] });
      }
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  return (
    <form onSubmit={onSubmit} className="space-y-4" noValidate>
      <FormError message={formError} />
      <div className="space-y-2">
        <Label htmlFor="org-name">Name</Label>
        <Input id="org-name" disabled={!editable} aria-invalid={Boolean(form.formState.errors.name)} {...form.register("name")} />
        <FieldError id="org-name-error" message={form.formState.errors.name?.message} />
      </div>
      <div className="space-y-2">
        <Label htmlFor="org-slug">URL slug</Label>
        <Input id="org-slug" disabled={!editable} aria-invalid={Boolean(form.formState.errors.slug)} aria-describedby="org-slug-hint" {...form.register("slug")} />
        <p id="org-slug-hint" className="text-xs text-muted-foreground">
          Used in the address of this organization&apos;s pages.
        </p>
        <FieldError id="org-slug-error" message={form.formState.errors.slug?.message} />
      </div>
      {editable ? (
        <Button type="submit" disabled={form.formState.isSubmitting}>
          {form.formState.isSubmitting ? "Saving…" : "Save changes"}
        </Button>
      ) : (
        <p className="text-sm text-muted-foreground">Only owners and admins can change organization settings.</p>
      )}
    </form>
  );
}

export function GeneralSettings({ org }: { org: string }) {
  const router = useRouter();
  const queryClient = useQueryClient();
  const me = useMe();
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [confirmation, setConfirmation] = useState("");
  const [actionError, setActionError] = useState<string | null>(null);

  const query = useQuery({
    queryKey: ["organization", org],
    queryFn: async () => (await api<Organization>(`/organizations/${org}`)).data,
  });

  const remove = useMutation({
    mutationFn: () => api(`/organizations/${org}`, { method: "DELETE", body: { confirmation } }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: meKey });
      toast.success("Organization deleted.");
      router.push("/");
    },
    onError: (error) => setActionError(errorMessage(error)),
  });

  const leave = useMutation({
    mutationFn: () => api(`/organizations/${org}/members/me`, { method: "DELETE" }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: meKey });
      toast.success("You left the organization.");
      router.push("/");
    },
    onError: (error) => toast.error(errorMessage(error)),
  });

  const organization = query.data;
  const isOwner = organization?.role === "owner" || can(me.data, org, "organization.delete");

  return (
    <>
      <PageHeader title="General settings" description="Manage the organization's name and address." />
      <QueryState query={query} loadingLabel="Loading organization…">
        {(item) => (
          <div className="max-w-2xl space-y-6">
            <Card>
              <CardHeader>
                <CardTitle>Organization details</CardTitle>
                <CardDescription>Your role: {item.role ?? "member"}</CardDescription>
              </CardHeader>
              <CardContent>
                <OrganizationForm key={`${item.id}-${item.updated_at}`} organization={item} />
              </CardContent>
            </Card>

            <Card className="border-destructive/40">
              <CardHeader>
                <CardTitle>Danger zone</CardTitle>
                <CardDescription>
                  {isOwner
                    ? "Deleting an organization permanently removes its projects, members and API keys."
                    : "Leave this organization. The owner must transfer ownership before leaving."}
                </CardDescription>
              </CardHeader>
              <CardContent>
                {isOwner ? (
                  <Button variant="destructive" onClick={() => setDeleteOpen(true)}>
                    Delete organization
                  </Button>
                ) : (
                  <Button variant="destructive" disabled={leave.isPending} onClick={() => leave.mutate()}>
                    {leave.isPending ? "Leaving…" : "Leave organization"}
                  </Button>
                )}
              </CardContent>
            </Card>
          </div>
        )}
      </QueryState>

      <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Delete {organization?.name}?</DialogTitle>
            <DialogDescription>
              Type <strong>{org}</strong> to confirm. This cannot be undone.
            </DialogDescription>
          </DialogHeader>
          <FormError message={actionError} />
          <div className="space-y-2">
            <Label htmlFor="delete-confirmation">Organization slug</Label>
            <Input id="delete-confirmation" value={confirmation} onChange={(event) => setConfirmation(event.target.value)} autoComplete="off" />
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDeleteOpen(false)}>
              Cancel
            </Button>
            <Button variant="destructive" disabled={confirmation !== org || remove.isPending} onClick={() => remove.mutate()}>
              {remove.isPending ? "Deleting…" : "Delete organization"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
