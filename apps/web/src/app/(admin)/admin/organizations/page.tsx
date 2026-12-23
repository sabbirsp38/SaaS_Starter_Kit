import type { Metadata } from "next";
import { AdminOrganizations } from "@/features/admin/admin";

export const metadata: Metadata = { title: "Admin organizations" };

export default function Page() {
  return <AdminOrganizations />;
}
