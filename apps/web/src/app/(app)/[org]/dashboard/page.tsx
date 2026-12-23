import type { Metadata } from "next";
import { Dashboard } from "@/features/organizations/dashboard";

export const metadata: Metadata = { title: "Dashboard" };

export default async function DashboardPage({ params }: { params: Promise<{ org: string }> }) {
  const { org } = await params;
  return <Dashboard org={decodeURIComponent(org)} />;
}
