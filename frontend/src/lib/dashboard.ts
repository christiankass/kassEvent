import type { Currency } from "./api";
import type { Source } from "./referral";

/** Tableau de bord de l'organisation (GET /dashboard?days=…). Montants en unités mineures, par devise. */
export const PERIODS = [7, 30, 90] as const;
export type Period = (typeof PERIODS)[number];

export type CurrencyAmount = { currency: Currency; orders: number; revenue: number };

export type Dashboard = {
  period: { days: Period };
  has_events: boolean;
  sales: {
    currency: Currency;
    revenue: number;
    net: number;
    orders: number;
    tickets: number;
    previous_revenue: number;
    previous_tickets: number;
  }[];
  visits: number;
  previous_visits: number;
  daily: { date: string; tickets: number; visits: number; revenue: Partial<Record<Currency, number>> }[];
  sources: { source: Source; visits: number; orders: number; sales: CurrencyAmount[] }[];
  upcoming: { id: string; title: string; starts_at: string; city: string; currency: Currency; tickets_sold: number; capacity: number; revenue: number }[];
  marketing: { kind: "campaign" | "social"; id: string; title: string; channels: Source[]; date: string; orders: number; sales: CurrencyAmount[] }[];
};

/** Évolution par rapport à la période précédente : null quand il n'y a rien à comparer. */
export function change(current: number, previous: number): number | null {
  return previous > 0 ? (current - previous) / previous : null;
}
