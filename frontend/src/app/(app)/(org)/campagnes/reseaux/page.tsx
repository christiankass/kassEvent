"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { Info, Plus } from "@phosphor-icons/react";
import { Alert, Button, buttonClass } from "@/components/ui";
import { api } from "@/lib/api";
import { actionErrorMessage } from "@/lib/errors";
import { format } from "@/lib/i18n/dictionaries";
import { useI18n } from "@/lib/i18n/I18nProvider";
import { useOrganization } from "@/lib/organization-context";
import { NETWORKS, type Network, type SocialIndex, type SocialPost } from "@/lib/social";
import { PageSkeleton } from "../../../PageSkeleton";
import app from "../../../app.module.css";
import { AccessGate } from "../../AccessGate";
import book from "../../contacts/contacts.module.css";
import campaigns from "../campaigns.module.css";
import { NetworkIcon } from "./NetworkIcon";
import styles from "./social.module.css";
import { CampaignTabs } from "./Tabs";

/** Réseaux sociaux : les comptes de l'organisation et ses publications. */
export default function SocialPage() {
  const { t, locale } = useI18n();
  const s = t.social;
  const { organization } = useOrganization();
  const organizationId = organization.id;
  const [index, setIndex] = useState<SocialIndex | null>(null);
  const [loadError, setLoadError] = useState<unknown>(null);
  const [error, setError] = useState<unknown>(null);
  const [pending, setPending] = useState(false);

  const load = useCallback(() => api<SocialIndex>("/social", { organizationId }), [organizationId]);

  useEffect(() => {
    let cancelled = false;
    load()
      .then((result) => !cancelled && setIndex(result))
      .catch((e) => !cancelled && setLoadError(e));
    return () => {
      cancelled = true;
    };
  }, [load]);

  if (loadError) return <AccessGate error={loadError} twoFactor={s.twoFactor} forbidden={s.forbidden} />;
  if (!index) return <PageSkeleton />;

  async function run(action: () => Promise<unknown>) {
    setPending(true);
    setError(null);
    try {
      await action();
      setIndex(await load());
    } catch (e) {
      setError(e);
    }
    setPending(false);
  }

  const connect = (network: Network) => run(() => api("/social/accounts", { method: "POST", body: { network }, organizationId }));
  const disconnect = (network: Network, id: string) =>
    run(async () => {
      if (window.confirm(format(s.disconnectConfirm, { network: t.stats.sources.names[network] }))) {
        await api(`/social/accounts/${id}`, { method: "DELETE", organizationId });
      }
    });

  const connected = NETWORKS.some((network) => index.networks[network].account);
  const demo = NETWORKS.some((network) => index.networks[network].demo);
  const date = new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" });
  const when = (post: SocialPost) =>
    post.status === "scheduled" && post.scheduled_at
      ? format(s.scheduledFor, { date: date.format(new Date(post.scheduled_at)) })
      : post.published_at
        ? format(s.publishedOn, { date: date.format(new Date(post.published_at)) })
        : "";

  return (
    <main className={`${app.main} ${book.page}`}>
      <CampaignTabs />
      <header className={campaigns.head}>
        <div>
          <h1 className={app.sectionTitle}>{s.title}</h1>
          <p className={book.lede}>{s.lede}</p>
        </div>
        {connected && (
          <Link href="/campagnes/reseaux/nouvelle" className={buttonClass("primary", campaigns.create)}>
            <Plus size={18} weight="bold" aria-hidden />
            {s.create}
          </Link>
        )}
      </header>

      {demo && (
        <p className={campaigns.demo}>
          <Info size={20} aria-hidden />
          {s.demo}
        </p>
      )}
      {error ? <Alert tone="error">{actionErrorMessage(error, t)}</Alert> : null}

      <section aria-labelledby="accounts" className={book.page}>
        <h2 id="accounts" className={styles.heading}>
          {s.accounts}
        </h2>
        <ul className={styles.accounts}>
          {NETWORKS.map((network) => {
            const info = index.networks[network];
            return (
              <li key={network} className={styles.account} data-connected={Boolean(info.account)}>
                <span className={styles.network}>
                  <NetworkIcon network={network} />
                  {t.stats.sources.names[network]}
                </span>
                <p className={styles.small}>{info.account ? info.account.name : info.available ? s.notConnected : s.unavailable}</p>
                {info.needs_image && <p className={styles.small}>{s.needsImage}</p>}
                {info.account ? (
                  <Button type="button" variant="secondary" onClick={() => disconnect(network, info.account!.id)} disabled={pending}>
                    {s.disconnect}
                  </Button>
                ) : (
                  <Button type="button" onClick={() => connect(network)} disabled={pending || !info.available}>
                    {s.connect}
                  </Button>
                )}
              </li>
            );
          })}
        </ul>
      </section>

      {!connected ? (
        <p className={book.empty}>{s.noAccount}</p>
      ) : index.data.length === 0 ? (
        <p className={book.empty}>{s.empty}</p>
      ) : (
        <ul className={book.list}>
          {index.data.map((post) => (
            <li key={post.id}>
              <Link href={`/campagnes/reseaux/${post.id}`} className={`${book.row} ${campaigns.link}`}>
                <div className={book.main}>
                  <span className={book.name}>{post.event?.title}</span>
                  <span className={book.meta}>{[post.targets.map((target) => t.stats.sources.names[target.network]).join(", "), when(post)].filter(Boolean).join(" · ")}</span>
                  <span className={book.meta}>{post.text.length > 90 ? `${post.text.slice(0, 90)}…` : post.text}</span>
                </div>
                <span className={`${book.status} ${styles.status} ${campaigns.pill}`} data-status={post.status}>
                  {s.status[post.status]}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </main>
  );
}
