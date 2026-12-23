"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { toast } from "sonner";
import { api } from "@/lib/api/client";
import type { Organization } from "@/lib/api/types";
import { meKey } from "@/lib/hooks";
import { FieldError, FormError, PageHeader } from "@/components/states";
import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { applyServerErrors } from "@/features/auth/auth-helpers";
import { slugify } from "./general-settings";

const schema = z.object({
  name: z.string().trim().min(1, "Enter an organization name.").max(255),
  slug: z
    .string()
    .trim()
    .max(60)
    .refine((value) => value === "" || /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(value), "Use lowercase letters, numbers and single hyphens.")
    .refine((value) => value === "" || value.length >= 2, "Slug must be at least 2 characters."),
});

export function NewOrganization() {
  const router = useRouter();
  const queryClient = useQueryClient();
  const [formError, setFormError] = useState<string | null>(null);
  const [slugEdited, setSlugEdited] = useState(false);
  const form = useForm<z.infer<typeof schema>>({ resolver: zodResolver(schema), defaultValues: { name: "", slug: "" } });

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      const result = await api<Organization>("/organizations", {
        method: "POST",
        body: { name: values.name, slug: values.slug || undefined },
      });
      await queryClient.invalidateQueries({ queryKey: meKey });
      toast.success("Organization created.");
      router.push(`/${result.data.slug}/dashboard`);
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  const nameField = form.register("name");

  return (
    <div className="max-w-xl">
      <PageHeader title="Create an organization" description="You become the owner of the new organization." />
      <Card>
        <CardContent className="pt-6">
          <form onSubmit={onSubmit} className="space-y-4" noValidate>
            <FormError message={formError} />
            <div className="space-y-2">
              <Label htmlFor="new-org-name">Organization name</Label>
              <Input
                id="new-org-name"
                autoFocus
                aria-invalid={Boolean(form.formState.errors.name)}
                {...nameField}
                onChange={(event) => {
                  void nameField.onChange(event);
                  if (!slugEdited) form.setValue("slug", slugify(event.target.value));
                }}
              />
              <FieldError id="new-org-name-error" message={form.formState.errors.name?.message} />
            </div>
            <div className="space-y-2">
              <Label htmlFor="new-org-slug">URL slug</Label>
              <Input
                id="new-org-slug"
                aria-invalid={Boolean(form.formState.errors.slug)}
                {...form.register("slug", { onChange: () => setSlugEdited(true) })}
              />
              <FieldError id="new-org-slug-error" message={form.formState.errors.slug?.message} />
            </div>
            <Button type="submit" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? "Creating…" : "Create organization"}
            </Button>
          </form>
        </CardContent>
      </Card>
    </div>
  );
}
