"use client";

import { useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { toast } from "sonner";
import { api } from "@/lib/api/client";
import type { User } from "@/lib/api/types";
import { meKey, useMe } from "@/lib/hooks";
import { FieldError, FormError, PageHeader, QueryState } from "@/components/states";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { applyServerErrors } from "@/features/auth/auth-helpers";

const schema = z.object({
  name: z.string().trim().min(1, "Enter your name.").max(255),
  email: z.email("Enter a valid email address."),
});

function ProfileForm({ user }: { user: User }) {
  const queryClient = useQueryClient();
  const [formError, setFormError] = useState<string | null>(null);
  const form = useForm<z.infer<typeof schema>>({
    resolver: zodResolver(schema),
    defaultValues: { name: user.name, email: user.email },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      await api("/me", { method: "PATCH", body: values });
      await queryClient.invalidateQueries({ queryKey: meKey });
      toast.success(values.email !== user.email ? "Profile updated. Verify your new email address." : "Profile updated.");
    } catch (error) {
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  return (
    <form onSubmit={onSubmit} className="space-y-4" noValidate>
      <FormError message={formError} />
      <div className="space-y-2">
        <Label htmlFor="profile-name">Name</Label>
        <Input id="profile-name" autoComplete="name" aria-invalid={Boolean(form.formState.errors.name)} {...form.register("name")} />
        <FieldError id="profile-name-error" message={form.formState.errors.name?.message} />
      </div>
      <div className="space-y-2">
        <Label htmlFor="profile-email">Email</Label>
        <div className="flex items-center gap-2">
          <Input id="profile-email" type="email" autoComplete="email" aria-invalid={Boolean(form.formState.errors.email)} {...form.register("email")} />
          <Badge variant={user.email_verified ? "success" : "warning"}>{user.email_verified ? "Verified" : "Unverified"}</Badge>
        </div>
        <FieldError id="profile-email-error" message={form.formState.errors.email?.message} />
        <p className="text-xs text-muted-foreground">Changing your email requires verifying the new address.</p>
      </div>
      <Button type="submit" disabled={form.formState.isSubmitting}>
        {form.formState.isSubmitting ? "Saving…" : "Save profile"}
      </Button>
    </form>
  );
}

export function ProfilePage() {
  const me = useMe();
  return (
    <>
      <PageHeader title="Profile" description="Update your personal information." />
      <div className="max-w-2xl">
        <Card>
          <CardHeader>
            <CardTitle>Personal information</CardTitle>
            <CardDescription>This information is visible to members of your organizations.</CardDescription>
          </CardHeader>
          <CardContent>
            <QueryState query={me} loadingLabel="Loading profile…">
              {(data) => <ProfileForm key={`${data.user.name}-${data.user.email}`} user={data.user} />}
            </QueryState>
          </CardContent>
        </Card>
      </div>
    </>
  );
}
