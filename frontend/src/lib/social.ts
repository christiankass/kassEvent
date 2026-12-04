/** Publications sur les réseaux sociaux (GET /social, /social/posts/{id}). */
export const NETWORKS = ["facebook", "instagram", "linkedin", "tiktok"] as const;
export type Network = (typeof NETWORKS)[number];
export type SocialPostStatus = "scheduled" | "publishing" | "published" | "partial" | "failed";

export type NetworkInfo = {
  available: boolean;
  demo: boolean;
  max_text: number;
  /** Ne publie qu'avec une image (l'affiche de l'événement). */
  needs_image: boolean;
  account: { id: string; name: string } | null;
};

export type SocialTarget = { network: Network; status: "queued" | "publishing" | "published" | "failed"; url: string | null; error: string | null };

export type SocialPost = {
  id: string;
  text: string;
  status: SocialPostStatus;
  event: { id: string; title: string } | null;
  scheduled_at: string | null;
  published_at: string | null;
  targets: SocialTarget[];
};

export type SocialPostDetail = SocialPost & {
  results: Partial<Record<Network, { link: string | null; visits: number; sales: { currency: string; orders: number; revenue: number }[] }>>;
};

export type SocialIndex = { networks: Record<Network, NetworkInfo>; data: SocialPost[] };
