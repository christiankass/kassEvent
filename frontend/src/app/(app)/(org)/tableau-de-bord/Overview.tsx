"use client";

import Link from "next/link";
import { useEffect, useState, type ReactNode } from "react";
import { Alert } from "@/components/ui";
import { BarChart } from "@/components/stats/BarChart";
import { MeterRow } from "@/components/stats/MeterRow";
import stats from "@/components/stats/stats.module.css";
import { ApiError, api, type Currency } from "@/lib/api";
import { change, PERIODS, type Dashboard, type Period } from "@/lib/dashboard";
import { formErrorMessage } from "@/lib/errors";
import { formatAmounts, formatPrice } from "@/lib/events";
import { format } from "@/lib/i18n/dictionaries";
import { useI18n } from "@/lib/i18n/I18nProvider";
import { useOrganization } from "@/lib/organization-context";
import { localDate, percent } from "@/lib/stats";
import { PageSkeleton } from "../../PageSkeleton";
import app from "../../app.module.css";
import events from "../evenements/events.module.css";
import styles from "./overview.module.css";

type Metric = "revenue" | "tickets" | "visits";

/**
 * Vue d'ensemble de l'organisation : ventes par devise comparées à la période d'avant, courbe jour
 * par jour, prochains événements, sources, campagnes et publications qui font vendre.
 * `empty` : ce qui s'affiche tant que l'organisation n'a aucun événement.
 */
export function Overview({ empty }: { empty: ReactNode }) {
  const { t, locale } = useI18n();
  const o = t.overview;
  const { organization, permissions } = useOrganization();
  const [days, setDays] = useState<Period>(30);
  const [data, setData] = useState<Dashboard | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [metric, setMetric] = useState<Metric>("revenue");
  const [currency, setCurrency] = useState<Currency | null>(null);

  useEffect(() => {
    let cancelled = false;
    api<{ data: Dashboard }>(`/dashboard?days=${days}`, { organizationId: organization.id })
      .then(({ data }) => {
        if (cancelled) return;
        setData(data);
        setError(null);
      })
      .catch((e) => !cancelled && setError(e));
    return () => {
      cancelled = true;
    };
  }, [days, organization.id]);

  // Rôle argent sans double authentification : le bandeau de la page l'explique déjà.
  if (error instanceof ApiError && error.code === "two_factor_required") return <>{empty}</>;
  if (data && !data.has_events) return <>{empty}</>;

  const header = (
    <header className={stats.header}>
      <div>
        <h2 className={app.sectionTitle}>{o.title}</h2>
        <p className={events.sectionLede}>{o.lede}</p>
      </div>
      <div className={stats.segmented} role="group" aria-label={o.period}>
        {PERIODS.map((value) => (
          <button key={value} type="button" aria-pressed={days === value} onClick={() => setDays(value)}>
            {o.periods[value]}
          </button>
        ))}
      </div>
    </header>
  );
  if (error) {
    return (
      <div className={`${stats.page} ${styles.overview}`}>
        {header}
        <Alert tone="error">{formErrorMessage(error, t) ?? t.common.genericError}</Alert>
      </div>
    );
  }
  // Pas encore de chiffres, ou ceux d'une autre période : on attend les bons.
  if (!data || data.period.days !== days) return <PageSkeleton />;

  const number = (value: number) => new Intl.NumberFormat(locale).format(value);
  const day = new Intl.DateTimeFormat(locale, { day: "numeric", month: "short", timeZone: "UTC" });
  const longDay = new Intl.DateTimeFormat(locale, { weekday: "short", day: "numeric", month: "long", timeZone: "UTC" });
  const when = new Intl.DateTimeFormat(locale, { weekday: "short", day: "numeric", month: "long", hour: "2-digit", minute: "2-digit", timeZone: "UTC" });
  const shortDate = new Intl.DateTimeFormat(locale, { day: "numeric", month: "short" });
  /** Note « par rapport à la période d'avant », ou rien quand il n'y a rien à comparer. */
  const compare = (current: number, previous: number) => {
    const rate = change(current, previous);
    const values = { days: String(data.period.days), rate: percent(Math.abs(rate ?? 0), locale) };
    const text =
      rate === null ? (current > 0 ? o.change.new : null) : Math.abs(rate) < 0.005 ? o.change.same : rate > 0 ? o.change.up : o.change.down;
    return text && <dd className={stats.tileNote}>{format(text, values)}</dd>;
  };

  // Devises vendues sur la période (une devise vendue seulement avant ne s'affiche pas à 0).
  const sold = data.sales.filter((s) => s.orders > 0);
  const main = sold[0];
  const orders = data.sales.reduce((sum, s) => sum + s.orders, 0);
  const tickets = data.sales.reduce((sum, s) => sum + s.tickets, 0);
  const previousTickets = data.sales.reduce((sum, s) => sum + s.previous_tickets, 0);
  const currencies = sold.map((s) => s.currency);
  const shown = currency && currencies.includes(currency) ? currency : (main?.currency ?? organization.currency);
  const money = (minor: number) => formatPrice(minor, shown, locale);
  const maxVisits = Math.max(...data.sources.map((row) => row.visits), 1);

  return (
    <div className={`${stats.page} ${styles.overview}`}>
      {header}

      <dl className={stats.tiles}>
        <div>
          <dt>{o.tiles.revenue}</dt>
          {sold.length === 0 ? (
            <dd className={stats.tileNote}>{o.tiles.none}</dd>
          ) : (
            sold.map((s) => <dd key={s.currency}>{formatPrice(s.revenue, s.currency, locale)}</dd>)
          )}
          {main && <dd className={stats.tileNote}>{format(o.tiles.net, { amount: formatPrice(main.net, main.currency, locale) })}</dd>}
          {main && compare(main.revenue, main.previous_revenue)}
        </div>
        <div>
          <dt>{o.tiles.tickets}</dt>
          <dd>{number(tickets)}</dd>
          <dd className={stats.tileNote}>{format(o.orders, { count: number(orders) })}</dd>
          {compare(tickets, previousTickets)}
        </div>
        <div>
          <dt>{o.tiles.visits}</dt>
          <dd>{number(data.visits)}</dd>
          <dd className={stats.tileNote}>
            {data.visits > 0 ? format(o.tiles.conversion, { rate: percent(Math.min(1, orders / data.visits), locale) }) : o.tiles.noConversion}
          </dd>
          {compare(data.visits, data.previous_visits)}
        </div>
        <div>
          <dt>{o.tiles.upcoming}</dt>
          <dd>{number(data.upcoming.length)}</dd>
          <dd className={stats.tileNote}>{o.tiles.upcomingNote}</dd>
        </div>
      </dl>

      <section className={app.panel} aria-labelledby="overview-daily">
        <div className={stats.sectionHead}>
          <h3 id="overview-daily" className={events.subheading}>
            {o.daily.title}
          </h3>
          <div className={stats.segmented} role="group" aria-label={o.daily.title}>
            {(["revenue", "tickets", "visits"] as const).map((key) => (
              <button key={key} type="button" aria-pressed={metric === key} onClick={() => setMetric(key)}>
                {o.daily[key]}
              </button>
            ))}
          </div>
        </div>
        {metric === "revenue" && currencies.length > 1 && (
          <div className={`${stats.segmented} ${styles.currencies}`} role="group" aria-label={o.daily.currency}>
            {currencies.map((code) => (
              <button key={code} type="button" aria-pressed={shown === code} onClick={() => setCurrency(code)}>
                {code}
              </button>
            ))}
          </div>
        )}
        <BarChart
          label={`${o.daily.title} · ${o.daily[metric]}`}
          formatValue={metric === "revenue" ? money : number}
          points={data.daily.map((row) => {
            const date = localDate(row.date);
            return {
              key: row.date,
              axis: day.format(date),
              label: longDay.format(date),
              value: metric === "revenue" ? (row.revenue[shown] ?? 0) : row[metric],
            };
          })}
        />
      </section>

      <div className={stats.columns}>
        <section className={app.panel} aria-labelledby="overview-upcoming">
          <h3 id="overview-upcoming" className={events.subheading}>
            {o.upcoming.title}
          </h3>
          {data.upcoming.length === 0 ? (
            <p className={events.sectionLede}>
              {o.upcoming.empty}{" "}
              {permissions.includes("events.manage") && (
                <Link href="/evenements/nouveau" className={styles.link}>
                  {o.upcoming.create}
                </Link>
              )}
            </p>
          ) : (
            <ul className={stats.rows}>
              {data.upcoming.map((event) => (
                <MeterRow
                  key={event.id}
                  name={
                    <Link href={`/evenements/${event.id}`} className={styles.link}>
                      {event.title}
                    </Link>
                  }
                  amount={formatPrice(event.revenue, event.currency, locale)}
                  ratio={event.capacity > 0 ? event.tickets_sold / event.capacity : 0}
                  meta={[
                    when.format(localDate(event.starts_at)),
                    event.city,
                    event.capacity > 0
                      ? format(o.upcoming.sold, { sold: number(event.tickets_sold), capacity: number(event.capacity), rate: percent(Math.min(1, event.tickets_sold / event.capacity), locale) })
                      : format(o.upcoming.soldNoCapacity, { sold: number(event.tickets_sold) }),
                  ].join(" · ")}
                />
              ))}
            </ul>
          )}
        </section>

        <section className={app.panel} aria-labelledby="overview-sources">
          <h3 id="overview-sources" className={events.subheading}>
            {o.sources.title}
          </h3>
          {data.sources.length === 0 ? (
            <p className={events.sectionLede}>{o.sources.empty}</p>
          ) : (
            <ul className={stats.rows}>
              {data.sources.map((row) => (
                <MeterRow
                  key={row.source}
                  name={t.stats.sources.names[row.source]}
                  amount={formatAmounts(row.sales, locale)}
                  ratio={row.visits / maxVisits}
                  meta={format(o.sources.meta, { visits: number(row.visits), orders: number(row.orders) })}
                />
              ))}
            </ul>
          )}
        </section>
      </div>

      <section className={app.panel} aria-labelledby="overview-marketing">
        <div className={stats.sectionHead}>
          <div>
            <h3 id="overview-marketing" className={events.subheading}>
              {o.marketing.title}
            </h3>
            <p className={events.sectionLede}>{o.marketing.lede}</p>
          </div>
          <Link href="/campagnes" className={styles.link}>
            {o.marketing.open}
          </Link>
        </div>
        {data.marketing.length === 0 ? (
          <p className={events.sectionLede}>{o.marketing.empty}</p>
        ) : (
          <ul className={`${stats.rows} ${styles.marketing}`}>
            {data.marketing.map((row) => (
              <li key={row.id}>
                <div className={stats.rowHead}>
                  <Link href={row.kind === "campaign" ? `/campagnes/${row.id}` : `/campagnes/reseaux/${row.id}`} className={`${stats.rowName} ${styles.link}`}>
                    {row.title}
                  </Link>
                  <span className={stats.figures}>{row.sales.length ? formatAmounts(row.sales, locale) : o.marketing.noSales}</span>
                </div>
                <span className={stats.rowMeta}>
                  {o.marketing[row.kind]} ·{" "}
                  {format(o.marketing.meta, {
                    channels: row.channels.map((channel) => t.stats.sources.names[channel]).join(", "),
                    date: shortDate.format(new Date(row.date)),
                  })}
                  {row.orders > 0 && ` · ${format(o.orders, { count: number(row.orders) })}`}
                </span>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
