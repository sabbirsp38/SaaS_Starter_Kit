import type { Metadata } from "next";
import { AdminPlans } from "@/features/admin/admin";

export const metadata: Metadata = { title: "Admin plans" };

export default function Page() {
  return <AdminPlans />;
}
