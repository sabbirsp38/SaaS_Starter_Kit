"use client";

import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { toast } from "sonner";
import { api, ApiError, errorMessage } from "@/lib/api/client";
import type { Invitation, Member } from "@/lib/api/types";
import { can, useMe } from "@/lib/hooks";
import { EmptyState, FieldError, FormError, PageHeader, QueryState } from "@/components/states";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input, NativeSelect } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { formatDate, titleCase } from "@/lib/utils";
import { applyServerErrors } from "@/features/auth/auth-helpers";

const inviteSchema = z.object({
  email: z.email("Enter a valid email address."),
  role: z.enum(["admin", "member"]),
});

type Confirmation = { title: string; description: string; action: string; run: () => Promise<unknown> };

export function MembersPage({ org }: { org: string }) {
  const me = useMe();
  const queryClient = useQueryClient();
  const [searchInput, setSearchInput] = useState("");
  const [search, setSearch] = useState("");
  const [formError, setFormError] = useState<string | null>(null);
  const [confirmation, setConfirmation] = useState<Confirmation | null>(null);
  const [confirmError, setConfirmError] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  const canManage = can(me.data, org, "members.manage");
  const canInvite = can(me.data, org, "invitations.manage");
  const isOwner = can(me.data, org, "organization.transfer_ownership");
  const currentRole = me.data?.organizations.find((organization) => organization.slug === org)?.role;

  const members = useQuery({
    queryKey: ["members", org, search],
    queryFn: async () => api<Member[]>(`/organizations/${org}/members`, { query: { search, per_page: 100 } }),
  });

  const invitations = useQuery({
    queryKey: ["invitations", org],
    queryFn: async () => (await api<Invitation[]>(`/organizations/${org}/invitations`, { query: { per_page: 100 } })).data,
    enabled: canInvite,
  });

  const form = useForm<z.infer<typeof inviteSchema>>({
    resolver: zodResolver(inviteSchema),
    defaultValues: { email: "", role: "member" },
  });

  const invite = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      await api(`/organizations/${org}/invitations`, { method: "POST", body: values });
      form.reset({ email: "", role: "member" });
      toast.success(`Invitation sent to ${values.email}.`);
      await queryClient.invalidateQueries({ queryKey: ["invitations", org] });
    } catch (error) {
      if (error instanceof ApiError && error.code === "plan_limit") {
        setFormError(`${error.message} Upgrade your plan to invite more members.`);
        return;
      }
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  async function run(key: string, action: () => Promise<unknown>, success: string) {
    setBusy(key);
    try {
      await action();
      toast.success(success);
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ["members", org] }),
        queryClient.invalidateQueries({ queryKey: ["invitations", org] }),
        queryClient.invalidateQueries({ queryKey: ["me"] }),
      ]);
      return true;
    } catch (error) {
      toast.error(errorMessage(error));
      return false;
    } finally {
      setBusy(null);
    }
  }

  return (
    <>
      <PageHeader title="Members" description="People who belong to this organization and pending invitations." />

      <div className="space-y-6">
        {canInvite ? (
          <Card>
            <CardHeader>
              <CardTitle>Invite a member</CardTitle>
              <CardDescription>Invitations expire after 7 days. Pending invitations count toward the seat limit.</CardDescription>
            </CardHeader>
            <CardContent>
              <form onSubmit={invite} className="grid gap-3 sm:grid-cols-[1fr_10rem_auto] sm:items-start" noValidate>
                <div className="space-y-2">
                  <Label htmlFor="invite-email">Email</Label>
                  <Input id="invite-email" type="email" aria-invalid={Boolean(form.formState.errors.email)} {...form.register("email")} />
                  <FieldError id="invite-email-error" message={form.formState.errors.email?.message} />
                </div>
                <div className="space-y-2">
                  <Label htmlFor="invite-role">Role</Label>
                  <NativeSelect id="invite-role" {...form.register("role")}>
                    <option value="member">Member</option>
                    <option value="admin">Admin</option>
                  </NativeSelect>
                </div>
                <Button type="submit" className="sm:mt-7" disabled={form.formState.isSubmitting}>
                  {form.formState.isSubmitting ? "Sending…" : "Send invitation"}
                </Button>
                <div className="sm:col-span-3">
                  <FormError message={formError} />
                </div>
              </form>
            </CardContent>
          </Card>
        ) : null}

        <Card>
          <CardHeader className="gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <CardTitle>Team</CardTitle>
              <CardDescription>Every organization has exactly one owner.</CardDescription>
            </div>
            <form
              role="search"
              className="flex gap-2"
              onSubmit={(event) => {
                event.preventDefault();
                setSearch(searchInput.trim());
              }}
            >
              <label htmlFor="member-search" className="sr-only">
                Search members
              </label>
              <Input id="member-search" placeholder="Search members" value={searchInput} onChange={(event) => setSearchInput(event.target.value)} />
              <Button type="submit" variant="outline">
                Search
              </Button>
            </form>
          </CardHeader>
          <CardContent>
            <QueryState
              query={members}
              loadingLabel="Loading members…"
              isEmpty={(result) => result.data.length === 0}
              empty={<EmptyState title="No members found" description="Try another search." />}
            >
              {(result) => (
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <caption className="sr-only">Members</caption>
                    <thead className="border-b border-border text-muted-foreground">
                      <tr>
                        <th scope="col" className="py-3 pr-4 font-medium">Member</th>
                        <th scope="col" className="py-3 pr-4 font-medium">Role</th>
                        <th scope="col" className="hidden py-3 pr-4 font-medium md:table-cell">Joined</th>
                        <th scope="col" className="py-3 text-right font-medium">
                          <span className="sr-only">Actions</span>
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {result.data.map((member) => {
                        const self = member.user_id === me.data?.user.id;
                        const editable = canManage && member.role !== "owner" && (currentRole === "owner" || member.role === "member");
                        const removable = member.role !== "owner" && (editable || self);
                        return (
                          <tr key={member.id}>
                            <td className="py-3 pr-4">
                              <p className="font-medium">
                                {member.name}
                                {self ? <span className="text-muted-foreground"> (you)</span> : null}
                              </p>
                              <p className="text-muted-foreground">{member.email}</p>
                            </td>
                            <td className="py-3 pr-4">
                              {editable ? (
                                <>
                                  <label htmlFor={`role-${member.id}`} className="sr-only">
                                    Role for {member.name}
                                  </label>
                                  <NativeSelect
                                    id={`role-${member.id}`}
                                    className="w-32"
                                    value={member.role}
                                    disabled={busy === `role-${member.id}`}
                                    onChange={(event) =>
                                      void run(
                                        `role-${member.id}`,
                                        () => api(`/organizations/${org}/members/${member.id}`, { method: "PATCH", body: { role: event.target.value } }),
                                        "Role updated.",
                                      )
                                    }
                                  >
                                    <option value="member">Member</option>
                                    <option value="admin">Admin</option>
                                  </NativeSelect>
                                </>
                              ) : (
                                <Badge variant={member.role === "owner" ? "default" : "secondary"}>{titleCase(member.role)}</Badge>
                              )}
                            </td>
                            <td className="hidden py-3 pr-4 md:table-cell">{formatDate(member.joined_at)}</td>
                            <td className="py-3 text-right">
                              <div className="flex flex-wrap justify-end gap-2">
                                {isOwner && member.role !== "owner" ? (
                                  <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                      setConfirmation({
                                        title: `Transfer ownership to ${member.name}?`,
                                        description: "You will become an admin. The new owner will control billing and organization deletion.",
                                        action: "Transfer ownership",
                                        run: () => api(`/organizations/${org}/members/${member.id}/transfer-ownership`, { method: "POST" }),
                                      })
                                    }
                                  >
                                    Make owner
                                  </Button>
                                ) : null}
                                {removable ? (
                                  <Button
                                    size="sm"
                                    variant="destructive"
                                    onClick={() =>
                                      setConfirmation({
                                        title: self ? "Leave this organization?" : `Remove ${member.name}?`,
                                        description: self ? "You will lose access to this organization." : "They will lose access to this organization.",
                                        action: self ? "Leave" : "Remove",
                                        run: () => api(`/organizations/${org}/members/${self ? "me" : member.id}`, { method: "DELETE" }),
                                      })
                                    }
                                  >
                                    {self ? "Leave" : "Remove"}
                                  </Button>
                                ) : null}
                              </div>
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}
            </QueryState>
          </CardContent>
        </Card>

        {canInvite ? (
          <Card>
            <CardHeader>
              <CardTitle>Invitations</CardTitle>
              <CardDescription>Invitations that have not been accepted.</CardDescription>
            </CardHeader>
            <CardContent>
              <QueryState
                query={invitations}
                loadingLabel="Loading invitations…"
                isEmpty={(items) => items.filter((item) => item.status !== "revoked").length === 0}
                empty={<EmptyState title="No pending invitations" />}
              >
                {(items) => (
                  <ul className="divide-y divide-border">
                    {items
                      .filter((item) => item.status !== "revoked")
                      .map((item) => (
                        <li key={item.id} className="flex flex-col gap-3 py-3 sm:flex-row sm:items-center sm:justify-between">
                          <div>
                            <p className="font-medium">{item.email}</p>
                            <p className="text-sm text-muted-foreground">
                              {titleCase(item.role)} · {item.status} · expires {formatDate(item.expires_at)}
                            </p>
                          </div>
                          <div className="flex gap-2">
                            <Button
                              size="sm"
                              variant="outline"
                              disabled={busy === `resend-${item.id}`}
                              onClick={() =>
                                void run(`resend-${item.id}`, () => api(`/organizations/${org}/invitations/${item.id}/resend`, { method: "POST" }), "Invitation resent.")
                              }
                            >
                              Resend
                            </Button>
                            {item.status === "pending" ? (
                              <Button
                                size="sm"
                                variant="destructive"
                                onClick={() =>
                                  setConfirmation({
                                    title: `Revoke invitation for ${item.email}?`,
                                    description: "The invitation link will stop working.",
                                    action: "Revoke",
                                    run: () => api(`/organizations/${org}/invitations/${item.id}`, { method: "DELETE" }),
                                  })
                                }
                              >
                                Revoke
                              </Button>
                            ) : null}
                          </div>
                        </li>
                      ))}
                  </ul>
                )}
              </QueryState>
            </CardContent>
          </Card>
        ) : null}
      </div>

      <Dialog
        open={confirmation !== null}
        onOpenChange={(open) => {
          if (!open) {
            setConfirmation(null);
            setConfirmError(null);
          }
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{confirmation?.title}</DialogTitle>
            <DialogDescription>{confirmation?.description}</DialogDescription>
          </DialogHeader>
          <FormError message={confirmError} />
          <DialogFooter>
            <Button variant="outline" onClick={() => setConfirmation(null)}>
              Cancel
            </Button>
            <Button
              variant={confirmation?.action === "Transfer ownership" ? "default" : "destructive"}
              disabled={busy === "confirm"}
              onClick={async () => {
                if (!confirmation) return;
                setBusy("confirm");
                try {
                  await confirmation.run();
                  toast.success("Done.");
                  setConfirmation(null);
                  await Promise.all([
                    queryClient.invalidateQueries({ queryKey: ["members", org] }),
                    queryClient.invalidateQueries({ queryKey: ["invitations", org] }),
                    queryClient.invalidateQueries({ queryKey: ["me"] }),
                  ]);
                } catch (error) {
                  setConfirmError(errorMessage(error));
                } finally {
                  setBusy(null);
                }
              }}
            >
              {confirmation?.action}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
