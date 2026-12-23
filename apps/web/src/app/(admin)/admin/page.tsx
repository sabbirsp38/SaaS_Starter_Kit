import type { Metadata } from "next";
import { AdminOverview } from "@/features/admin/admin";

export const metadata: Metadata = { title: "Admin" };

export default function Page() {
  return <AdminOverview />;
}
