import type { Metadata } from "next";
import { ProjectsPage } from "@/features/projects/projects";

export const metadata: Metadata = { title: "Projects" };

export default async function Page({ params }: { params: Promise<{ org: string }> }) {
  const { org } = await params;
  return <ProjectsPage org={decodeURIComponent(org)} />;
}
