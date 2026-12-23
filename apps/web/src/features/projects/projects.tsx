"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { toast } from "sonner";
import { Plus, Search } from "lucide-react";
import { api, ApiError, errorMessage } from "@/lib/api/client";
import type { Project } from "@/lib/api/types";
import { can, useMe } from "@/lib/hooks";
import { EmptyState, FieldError, FormError, PageHeader, QueryState } from "@/components/states";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input, NativeSelect, Textarea } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { cn, formatDate, titleCase } from "@/lib/utils";
import { applyServerErrors } from "@/features/auth/auth-helpers";

export const projectSchema = z.object({
  name: z.string().trim().min(2, "Name must be at least 2 characters.").max(120, "Name must be at most 120 characters."),
  description: z.string().max(5000, "Description must be at most 5000 characters."),
  status: z.enum(["active", "archived", "completed"]),
});

export type ProjectValues = z.infer<typeof projectSchema>;

function statusVariant(status: string) {
  if (status === "active") return "success" as const;
  if (status === "completed") return "default" as const;
  return "secondary" as const;
}

export function ProjectForm({
  org,
  project,
  onSaved,
  onCancel,
}: {
  org: string;
  project?: Project;
  onSaved: (project: Project) => void;
  onCancel?: () => void;
}) {
  const [formError, setFormError] = useState<string | null>(null);
  const form = useForm<ProjectValues>({
    resolver: zodResolver(projectSchema),
    defaultValues: {
      name: project?.name ?? "",
      description: project?.description ?? "",
      status: project?.status ?? "active",
    },
  });

  const onSubmit = form.handleSubmit(async (values) => {
    setFormError(null);
    try {
      const result = project
        ? await api<Project>(`/organizations/${org}/projects/${project.id}`, { method: "PATCH", body: values })
        : await api<Project>(`/organizations/${org}/projects`, { method: "POST", body: values });
      onSaved(result.data);
    } catch (error) {
      if (error instanceof ApiError && error.code === "plan_limit") {
        setFormError(`${error.message} Upgrade your plan to add more projects.`);
        return;
      }
      applyServerErrors(error, form.setError, setFormError);
    }
  });

  const errors = form.formState.errors;

  return (
    <form onSubmit={onSubmit} className="space-y-4" noValidate>
      <FormError message={formError} />
      <div className="space-y-2">
        <Label htmlFor="project-name">Name</Label>
        <Input id="project-name" aria-invalid={Boolean(errors.name)} aria-describedby={errors.name ? "project-name-error" : undefined} {...form.register("name")} />
        <FieldError id="project-name-error" message={errors.name?.message} />
      </div>
      <div className="space-y-2">
        <Label htmlFor="project-description">Description</Label>
        <Textarea id="project-description" aria-invalid={Boolean(errors.description)} {...form.register("description")} />
        <FieldError id="project-description-error" message={errors.description?.message} />
      </div>
      <div className="space-y-2">
        <Label htmlFor="project-status">Status</Label>
        <NativeSelect id="project-status" {...form.register("status")}>
          <option value="active">Active</option>
          <option value="completed">Completed</option>
          <option value="archived">Archived</option>
        </NativeSelect>
      </div>
      <DialogFooter>
        {onCancel ? (
          <Button variant="outline" onClick={onCancel}>
            Cancel
          </Button>
        ) : null}
        <Button type="submit" disabled={form.formState.isSubmitting}>
          {form.formState.isSubmitting ? "Saving…" : project ? "Save changes" : "Create project"}
        </Button>
      </DialogFooter>
    </form>
  );
}

export function ProjectsPage({ org }: { org: string }) {
  const me = useMe();
  const router = useRouter();
  const queryClient = useQueryClient();
  const [searchInput, setSearchInput] = useState("");
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [sort, setSort] = useState("-created_at");
  const [cursor, setCursor] = useState<string | null>(null);
  const [history, setHistory] = useState<(string | null)[]>([]);
  const [createOpen, setCreateOpen] = useState(false);

  const query = useQuery({
    queryKey: ["projects", org, search, status, sort, cursor],
    queryFn: async () =>
      api<Project[]>(`/organizations/${org}/projects`, {
        query: { search, status, sort, cursor, per_page: 20 },
      }),
  });

  const canCreate = can(me.data, org, "projects.create");

  function resetPaging() {
    setCursor(null);
    setHistory([]);
  }

  return (
    <>
      <PageHeader
        title="Projects"
        description="Create and manage projects for this organization."
        actions={
          canCreate ? (
            <Button onClick={() => setCreateOpen(true)}>
              <Plus aria-hidden="true" />
              New project
            </Button>
          ) : null
        }
      />

      <form
        role="search"
        className="mb-6 grid gap-3 sm:grid-cols-[1fr_auto_auto_auto]"
        onSubmit={(event) => {
          event.preventDefault();
          setSearch(searchInput.trim());
          resetPaging();
        }}
      >
        <div className="relative">
          <label htmlFor="project-search" className="sr-only">
            Search projects
          </label>
          <Search className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-muted-foreground" aria-hidden="true" />
          <Input id="project-search" className="pl-9" placeholder="Search projects" value={searchInput} onChange={(event) => setSearchInput(event.target.value)} />
        </div>
        <div>
          <label htmlFor="project-filter-status" className="sr-only">
            Filter by status
          </label>
          <NativeSelect
            id="project-filter-status"
            value={status}
            onChange={(event) => {
              setStatus(event.target.value);
              resetPaging();
            }}
          >
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="completed">Completed</option>
            <option value="archived">Archived</option>
          </NativeSelect>
        </div>
        <div>
          <label htmlFor="project-sort" className="sr-only">
            Sort projects
          </label>
          <NativeSelect
            id="project-sort"
            value={sort}
            onChange={(event) => {
              setSort(event.target.value);
              resetPaging();
            }}
          >
            <option value="-created_at">Newest first</option>
            <option value="created_at">Oldest first</option>
            <option value="name">Name A–Z</option>
            <option value="-name">Name Z–A</option>
            <option value="-updated_at">Recently updated</option>
          </NativeSelect>
        </div>
        <Button type="submit" variant="outline">
          Search
        </Button>
      </form>

      <QueryState
        query={query}
        loadingLabel="Loading projects…"
        isEmpty={(result) => result.data.length === 0}
        empty={
          <EmptyState
            title={search || status ? "No projects match your filters" : "No projects yet"}
            description={search || status ? "Try a different search or status." : "Create your first project to get started."}
            action={
              canCreate && !search && !status ? (
                <Button onClick={() => setCreateOpen(true)}>
                  <Plus aria-hidden="true" />
                  New project
                </Button>
              ) : null
            }
          />
        }
      >
        {(result) => (
          <div className="space-y-4">
            <Card>
              <CardContent className="p-0">
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <caption className="sr-only">Projects</caption>
                    <thead className="border-b border-border bg-muted/50 text-muted-foreground">
                      <tr>
                        <th scope="col" className="px-4 py-3 font-medium">Name</th>
                        <th scope="col" className="px-4 py-3 font-medium">Status</th>
                        <th scope="col" className="hidden px-4 py-3 font-medium md:table-cell">Created by</th>
                        <th scope="col" className="hidden px-4 py-3 font-medium sm:table-cell">Updated</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {result.data.map((project) => (
                        <tr key={project.id} className="hover:bg-muted/40">
                          <td className="px-4 py-3">
                            <Link href={`/${org}/projects/${project.id}`} className="font-medium hover:underline">
                              {project.name}
                            </Link>
                            {project.description ? <p className="line-clamp-1 text-muted-foreground">{project.description}</p> : null}
                          </td>
                          <td className="px-4 py-3">
                            <Badge variant={statusVariant(project.status)}>{titleCase(project.status)}</Badge>
                          </td>
                          <td className="hidden px-4 py-3 md:table-cell">{project.created_by?.name ?? "—"}</td>
                          <td className="hidden px-4 py-3 sm:table-cell">{formatDate(project.updated_at)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
            <nav aria-label="Project pages" className="flex items-center justify-between">
              <Button
                variant="outline"
                disabled={history.length === 0}
                onClick={() => {
                  const previous = [...history];
                  const target = previous.pop() ?? null;
                  setHistory(previous);
                  setCursor(target);
                }}
              >
                Previous
              </Button>
              <Button
                variant="outline"
                disabled={!result.meta.next_cursor}
                onClick={() => {
                  setHistory([...history, cursor]);
                  setCursor(result.meta.next_cursor ?? null);
                }}
              >
                Next
              </Button>
            </nav>
          </div>
        )}
      </QueryState>

      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>New project</DialogTitle>
            <DialogDescription>Add a project to this organization.</DialogDescription>
          </DialogHeader>
          {createOpen ? (
            <ProjectForm
              org={org}
              onCancel={() => setCreateOpen(false)}
              onSaved={(project) => {
                setCreateOpen(false);
                void queryClient.invalidateQueries({ queryKey: ["projects", org] });
                void queryClient.invalidateQueries({ queryKey: ["dashboard", org] });
                toast.success("Project created.");
                router.push(`/${org}/projects/${project.id}`);
              }}
            />
          ) : null}
        </DialogContent>
      </Dialog>
    </>
  );
}

export function ProjectDetail({ org, id }: { org: string; id: string }) {
  const me = useMe();
  const router = useRouter();
  const queryClient = useQueryClient();
  const [confirmDelete, setConfirmDelete] = useState(false);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const query = useQuery({
    queryKey: ["project", org, id],
    queryFn: async () => (await api<Project>(`/organizations/${org}/projects/${id}`)).data,
  });

  const remove = useMutation({
    mutationFn: () => api(`/organizations/${org}/projects/${id}`, { method: "DELETE" }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ["projects", org] });
      void queryClient.invalidateQueries({ queryKey: ["dashboard", org] });
      toast.success("Project deleted.");
      router.push(`/${org}/projects`);
    },
    onError: (error) => setDeleteError(errorMessage(error)),
  });

  const project = query.data;
  const isCreator = Boolean(project?.created_by && me.data && project.created_by.id === me.data.user.id);
  const canUpdate = can(me.data, org, "projects.update");
  const canDelete = can(me.data, org, "projects.delete") || (isCreator && can(me.data, org, "projects.update"));

  return (
    <>
      <div className="mb-4">
        <Link href={`/${org}/projects`} className={cn(buttonVariants({ variant: "link" }), "px-0")}>
          ← Back to projects
        </Link>
      </div>
      <QueryState query={query} loadingLabel="Loading project…">
        {(item) => (
          <div className="space-y-6">
            <PageHeader
              title={item.name}
              description={`Created ${formatDate(item.created_at)}${item.created_by?.name ? ` by ${item.created_by.name}` : ""}`}
              actions={<Badge variant={statusVariant(item.status)}>{titleCase(item.status)}</Badge>}
            />
            <Card>
              <CardContent className="pt-6">
                {canUpdate ? (
                  <ProjectForm
                    key={item.updated_at ?? item.id}
                    org={org}
                    project={item}
                    onSaved={(saved) => {
                      queryClient.setQueryData(["project", org, id], saved);
                      void queryClient.invalidateQueries({ queryKey: ["projects", org] });
                      toast.success("Project updated.");
                    }}
                  />
                ) : (
                  <p className="whitespace-pre-wrap text-sm">{item.description || "No description."}</p>
                )}
              </CardContent>
            </Card>
            {canDelete ? (
              <Card className="border-destructive/40">
                <CardContent className="flex flex-col gap-3 pt-6 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <p className="font-medium">Delete project</p>
                    <p className="text-sm text-muted-foreground">This permanently removes the project.</p>
                  </div>
                  <Button variant="destructive" onClick={() => setConfirmDelete(true)}>
                    Delete project
                  </Button>
                </CardContent>
              </Card>
            ) : null}
          </div>
        )}
      </QueryState>

      <Dialog open={confirmDelete} onOpenChange={setConfirmDelete}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Delete this project?</DialogTitle>
            <DialogDescription>This action cannot be undone.</DialogDescription>
          </DialogHeader>
          <FormError message={deleteError} />
          <DialogFooter>
            <Button variant="outline" onClick={() => setConfirmDelete(false)}>
              Cancel
            </Button>
            <Button variant="destructive" disabled={remove.isPending} onClick={() => remove.mutate()}>
              {remove.isPending ? "Deleting…" : "Delete"}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
