import type { Metadata } from "next";
import { ProjectDetail } from "@/features/projects/projects";

export const metadata: Metadata = { title: "Project" };

export default async function Page({ params }: { params: Promise<{ org: string; project: string }> }) {
  const { org, project } = await params;
  return <ProjectDetail org={decodeURIComponent(org)} id={project} />;
}
