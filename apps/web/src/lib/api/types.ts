export type User = {
  id: string;
  name: string;
  email: string;
  email_verified: boolean;
  two_factor_enabled: boolean;
  is_super_admin: boolean;
  has_password: boolean;
  suspended_at: string | null;
  created_at: string | null;
  organizations_count?: number;
};

export type Organization = {
  id: string;
  name: string;
  slug: string;
  owner_id: string;
  role?: "owner" | "admin" | "member";
  plan_key: string;
  billing_interval: string | null;
  subscription_status: string | null;
  suspended_at: string | null;
  members_count?: number;
  created_at: string | null;
  updated_at: string | null;
  owner?: { id: string; name: string; email: string } | null;
  subscription?: {
    plan_key: string;
    interval: string | null;
    status: string | null;
    ends_at: string | null;
    stripe_customer: string | null;
  };
};

export type Me = {
  user: User;
  organizations: Organization[];
  permissions: Record<string, string[]>;
  unread_notifications: number;
  impersonation:
    | { active: false }
    | { active: true; impersonator: { id: string; name: string; email: string } };
};

export type Project = {
  id: string;
  organization_id: string;
  name: string;
  description: string | null;
  status: "active" | "archived" | "completed";
  created_by: { id: string; name?: string } | null;
  created_at: string | null;
  updated_at: string | null;
};

export type Member = {
  id: string;
  user_id: string;
  name: string | null;
  email: string | null;
  role: "owner" | "admin" | "member";
  joined_at: string | null;
};

export type Invitation = {
  id: string;
  email: string;
  role: string;
  status: string;
  expires_at: string | null;
  invited_by?: string | null;
  organization?: { name: string; slug: string };
  created_at: string | null;
};

export type ApiKey = {
  id: string;
  name: string;
  prefix: string;
  scopes: string[];
  last_used_at: string | null;
  revoked_at: string | null;
  created_at: string | null;
  key?: string;
};

export type Plan = {
  id: string;
  key: string;
  name: string;
  description: string | null;
  currency: string;
  prices: { monthly: number; yearly: number };
  limits: { seats: number | null; projects: number | null; api_keys: number | null };
  features: string[];
  sort_order: number;
};

export type Billing = {
  provider: string;
  plan: Plan;
  interval: string | null;
  status: string | null;
  cancel_at: string | null;
  current_period_ends_at: string | null;
  pending_change: { plan_key: string; interval: string | null; effective_at: string | null } | null;
  usage: { seats: number; projects: number; api_keys: number };
  payment_method: { type: string; last_four: string | null } | null;
};

export type Invoice = {
  id: string;
  number: string | null;
  amount_paid: number;
  currency: string;
  status: string;
  hosted_invoice_url: string | null;
  issued_at: string | null;
};

export type SessionItem = {
  id: string;
  ip_address: string | null;
  user_agent: string | null;
  device: string;
  last_active_at: string | null;
  is_current: boolean;
};

export type NotificationItem = {
  id: string;
  type: string;
  title: string;
  message: string;
  url: string | null;
  organization_id: string | null;
  read_at: string | null;
  created_at: string | null;
};

export type NotificationPreferences = {
  email_invitations: boolean;
  email_billing: boolean;
  email_security: boolean;
  email_projects: boolean;
  in_app: boolean;
};

export type AuditLog = {
  id: string;
  organization_id: string | null;
  organization?: string | null;
  actor?: { id: string; name: string; email: string } | null;
  impersonator_id: string | null;
  action: string;
  target_type: string | null;
  target_id: string | null;
  meta: Record<string, unknown> | null;
  ip: string | null;
  created_at: string | null;
};

export type Dashboard = {
  organization: { id: string; name: string; slug: string; role: string };
  stats: { members: number; projects: number; active_projects: number; pending_invitations: number };
  plan: { key: string; name: string; limits: Plan["limits"]; seats_used: number };
  recent_projects: Project[];
  recent_activity: { id: string; action: string; actor: string | null; created_at: string | null }[];
};
