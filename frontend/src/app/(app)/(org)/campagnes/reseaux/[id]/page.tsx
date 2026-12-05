"use client";

import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { ArrowLeft } from "@phosphor-icons/react";
import { Alert, Button } from "@/components/ui";
import { api } from "@/lib/api";
import { actionErrorMessage } from "@/lib/errors";
import { formatPrice } from "@/lib/events";
import { format } from "@/lib/i18n/dictionaries";
import { useI18n } from "@/lib/i18n/I18nProvider";
import { useOrganization } from "@/lib/organization-context";
import type { SocialPostDetail } from "@/lib/social";
import { PageSkeleton } from "../../../../PageSkeleton";
import app from "../../../../app.module.css";
import { AccessGate } from "../../../AccessGate";
import book from "../../../contacts/contacts.module.css";
import campaigns from "../../campaigns.module.css";
import { NetworkIcon } from "../NetworkIcon";
import styles from "../social.module.css";

const POLL_MS = 5000;

/** Une publication : son état sur chaque réseau, puis les visites et ventes que chacun rapporte. */
export default function SocialPostPage() {
  const { id } = useParams<{ id: string }>();
  const { t, locale } = useI18n();
  const s = t.social;
  const router = useRouter();
  const { organization } = useOrganization();
  const organizationId = organization.id;
  const [post, setPost] = useState<SocialPostDetail | null>(null);
  const [loadError, setLoadError] = useState<unknown>(null);
  const [error, setError] = useState<unknown>(null);
  const [pending, setPending] = useState(false);

  const load = useCallback(
    () => api<{ data: SocialPostDetail }>(`/social/posts/${id}`, { organizationId }).then(({ data }) => data),
    [id, organizationId],
  );

  useEffect(() => {
    let cancelled = false;
    load()
      .then((data) => !cancelled && setPost(data))
      .catch((err) => !cancelled && setLoadError(err));
    return () => {
      cancelled = true;
    };
  }, [load]);

  // Publication en cours : l'état de chaque réseau avance.
  const publishing = post?.status === "publishing";
  useEffect(() => {
    if (!publishing) return;
    const timer = setInterval(() => load().then(setPost).catch(() => {}), POLL_MS);
    return () => clearInterval(timer);
  }, [publishing, load]);

  if (loadError) return <AccessGate error={loadError} twoFactor={s.twoFactor} forbidden={s.forbidden} />;
  if (!post) return <PageSkeleton />;

  const date = new Intl.DateTimeFormat(locale, { dateStyle: "full", timeStyle: "short" });
  const number = (value: number) => new Intl.NumberFormat(locale).format(value);

  async function cancel() {
    if (!window.confirm(s.editor.cancelConfirm)) return;
    setPending(true);
    setError(null);
    try {
      await api(`/social/posts/${id}`, { method: "DELETE", organizationId });
      router.push("/campagnes/reseaux");
    } catch (err) {
      setError(err);
      setPending(false);
    }
  }

  return (
    <main className={`${app.main} ${book.page}`}>
      <header>
        <Link href="/campagnes/reseaux" className={campaigns.back}>
          <ArrowLeft size={18} aria-hidden />
          {s.back}
        </Link>
      </header>
      <div>
        <h1 className={app.sectionTitle}>{post.event?.title}</h1>
        <p className={book.lede}>
          {[
            post.status !== "published" && s.status[post.status],
            post.status === "scheduled" && post.scheduled_at && format(s.scheduledFor, { date: date.format(new Date(post.scheduled_at)) }),
            post.published_at && format(s.publishedOn, { date: date.format(new Date(post.published_at)) }),
          ]
            .filter(Boolean)
            .join(" · ")}
        </p>
      </div>
      <p className={`${app.panel} ${styles.cardText}`}>{post.text}</p>
      {error ? <Alert tone="error">{actionErrorMessage(error, t)}</Alert> : null}
      {post.status === "scheduled" && (
        <div className={campaigns.actions}>
          <Button type="button" variant="danger" onClick={cancel} disabled={pending}>
            {s.editor.cancel}
          </Button>
        </div>
      )}

      <ul className={styles.results}>
        {post.targets.map((target) => {
          const result = post.results[target.network];
          const orders = result?.sales.reduce((sum, sale) => sum + sale.orders, 0) ?? 0;
          return (
            <li key={target.network} className={styles.result}>
              <div className={styles.resultHead}>
                <span className={styles.network}>
                  <NetworkIcon network={target.network} />
                  {t.stats.sources.names[target.network]}
                </span>
                <span className={`${book.status} ${styles.status}`} data-status={target.status}>
                  {s.targetStatus[target.status]}
                </span>
              </div>
              {target.error && <p className={styles.small}>{target.error}</p>}
              {target.status === "published" && result && (
                <>
                  <dl className={styles.figures}>
                    <div>
                      <dt>{s.report.visits}</dt>
                      <dd>{number(result.visits)}</dd>
                    </div>
                    <div>
                      <dt>{s.report.sales}</dt>
                      <dd>{result.sales.length ? result.sales.map((sale) => formatPrice(sale.revenue, sale.currency, locale)).join(" + ") : "–"}</dd>
                    </div>
                    <div>
                      <dt>{s.report.orders}</dt>
                      <dd>{number(orders)}</dd>
                    </div>
                  </dl>
                  {result.link && (
                    <p className={styles.small}>
                      {s.report.link} : {result.link}
                    </p>
                  )}
                  {target.url && (
                    <a className={campaigns.back} href={target.url} target="_blank" rel="noopener noreferrer">
                      {s.report.open}
                    </a>
                  )}
                </>
              )}
            </li>
          );
        })}
      </ul>
      {post.status !== "scheduled" && <p className={campaigns.hint}>{s.report.hint}</p>}
    </main>
  );
}
