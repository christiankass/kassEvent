"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { ArrowLeft } from "@phosphor-icons/react";
import { Alert, Button, Field, Select, TextArea } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { actionErrorMessage } from "@/lib/errors";
import { publicEventUrl, type EventData } from "@/lib/events";
import { format } from "@/lib/i18n/dictionaries";
import { useI18n } from "@/lib/i18n/I18nProvider";
import { useOrganization } from "@/lib/organization-context";
import { trackedUrl } from "@/lib/referral";
import { NETWORKS, type Network, type SocialIndex, type SocialPost } from "@/lib/social";
import { PageSkeleton } from "../../../../PageSkeleton";
import app from "../../../../app.module.css";
import { AccessGate } from "../../../AccessGate";
import book from "../../../contacts/contacts.module.css";
import campaigns from "../../campaigns.module.css";
import { NetworkIcon } from "../NetworkIcon";
import styles from "../social.module.css";

/** Nouvelle publication : un événement publié, les réseaux connectés, un texte, un aperçu par réseau. */
export default function NewSocialPostPage() {
  const { t } = useI18n();
  const s = t.social;
  const e = s.editor;
  const router = useRouter();
  const { organization } = useOrganization();
  const organizationId = organization.id;

  const [index, setIndex] = useState<SocialIndex | null>(null);
  const [events, setEvents] = useState<EventData[]>([]);
  const [loadError, setLoadError] = useState<unknown>(null);
  const [error, setError] = useState<unknown>(null);
  const [pending, setPending] = useState(false);
  const [eventId, setEventId] = useState("");
  const [chosen, setChosen] = useState<Network[]>([]);
  const [text, setText] = useState("");
  const [at, setAt] = useState("");

  useEffect(() => {
    let cancelled = false;
    Promise.all([api<SocialIndex>("/social", { organizationId }), api<{ data: EventData[] }>("/events", { organizationId })])
      .then(([social, { data }]) => {
        if (cancelled) return;
        setIndex(social);
        setEvents(data.filter((event) => event.status === "published"));
        setChosen(NETWORKS.filter((network) => social.networks[network].account && social.networks[network].available));
      })
      .catch((err) => !cancelled && setLoadError(err));
    return () => {
      cancelled = true;
    };
  }, [organizationId]);

  if (loadError) return <AccessGate error={loadError} twoFactor={s.twoFactor} forbidden={s.forbidden} />;
  if (!index) return <PageSkeleton />;

  const event = events.find((candidate) => candidate.id === eventId);
  const connected = NETWORKS.filter((network) => index.networks[network].account && index.networks[network].available);
  // Sans affiche, Instagram et TikTok ne peuvent pas publier : ils sortent du choix.
  const blocked = (network: Network) => Boolean(event && !event.cover_url && index.networks[network].needs_image);
  const selected = chosen.filter((network) => !blocked(network));
  const max = Math.min(...(selected.length ? selected : connected).map((network) => index.networks[network].max_text));
  const fieldError = (name: string) => (error instanceof ApiError ? error.field(name) : undefined);
  const toggle = (network: Network) => setChosen((list) => (list.includes(network) ? list.filter((n) => n !== network) : [...list, network]));
  const link = event ? publicEventUrl(event.slug) : "";

  async function publish(scheduledAt: string | null) {
    const names = selected.map((network) => t.stats.sources.names[network]).join(", ");
    if (!scheduledAt && !window.confirm(format(e.publishConfirm, { networks: names }))) return;
    setPending(true);
    setError(null);
    try {
      const { data } = await api<{ data: SocialPost }>("/social/posts", {
        method: "POST",
        body: { event_id: eventId, networks: selected, text, scheduled_at: scheduledAt },
        organizationId,
      });
      router.push(`/campagnes/reseaux/${data.id}`);
    } catch (err) {
      setError(err);
      setPending(false);
    }
  }

  const ready = Boolean(event) && selected.length > 0 && text.trim().length > 0 && text.length <= max;

  return (
    <main className={`${app.main} ${book.page}`}>
      <header>
        <Link href="/campagnes/reseaux" className={campaigns.back}>
          <ArrowLeft size={18} aria-hidden />
          {s.back}
        </Link>
      </header>
      <h1 className={app.sectionTitle}>{e.title}</h1>
      {connected.some((network) => index.networks[network].demo) && <p className={campaigns.demo}>{s.demo}</p>}

      <form
        className={`${app.panel} ${campaigns.form}`}
        onSubmit={(ev) => {
          ev.preventDefault();
          publish(null);
        }}
      >
        <Select label={e.event} hint={e.eventHint} value={eventId} onChange={(ev) => setEventId(ev.target.value)} required error={fieldError("event_id")}>
          <option value="">{e.chooseEvent}</option>
          {events.map((option) => (
            <option key={option.id} value={option.id}>
              {option.title}
            </option>
          ))}
        </Select>

        <fieldset className={app.fieldset}>
          <legend className={app.legend}>{e.networks}</legend>
          <div className={app.choices}>
            {connected.map((network) => (
              <label key={network} className={app.choice}>
                <input type="checkbox" checked={selected.includes(network)} disabled={blocked(network)} onChange={() => toggle(network)} />
                <span className={app.choiceTitle}>{t.stats.sources.names[network]}</span>
                <span className={app.choiceHint}>
                  {index.networks[network].account!.name}
                  {index.networks[network].needs_image ? ` · ${s.needsImage}` : ""}
                </span>
              </label>
            ))}
          </div>
          {fieldError("networks") && <p className={campaigns.hint}>{fieldError("networks")}</p>}
        </fieldset>
        {event && !event.cover_url && connected.some((network) => index.networks[network].needs_image) && <p className={campaigns.hint}>{e.noCover}</p>}

        <TextArea
          label={e.text}
          hint={format(e.textHint, { count: String(text.length), max: String(max) })}
          value={text}
          onChange={(ev) => setText(ev.target.value)}
          rows={6}
          maxLength={max}
          required
          error={fieldError("text")}
        />

        {event && selected.length > 0 && (
          <section aria-label={e.preview} className={book.page}>
            <h2 className={styles.heading}>{e.preview}</h2>
            <div className={styles.previews}>
              {selected.map((network) => (
                <figure key={network} className={styles.card} data-network={network}>
                  <figcaption className={styles.cardHead}>
                    <NetworkIcon network={network} size={18} />
                    {index.networks[network].account!.name}
                  </figcaption>
                  {event.cover_url && (
                    // eslint-disable-next-line @next/next/no-img-element -- affiche servie par le stockage, taille libre
                    <img className={styles.cardImage} src={event.cover_url} alt="" />
                  )}
                  <p className={styles.cardText}>{text || "…"}</p>
                  <span className={styles.cardLink}>{`${trackedUrl(link, network)}&cmp=…`}</span>
                </figure>
              ))}
            </div>
            {selected.some((network) => network === "instagram" || network === "tiktok") && <p className={campaigns.hint}>{e.linkInBio}</p>}
          </section>
        )}

        {error ? <Alert tone="error">{actionErrorMessage(error, t)}</Alert> : null}

        <div className={campaigns.actions}>
          <Button type="submit" disabled={pending || !ready}>
            {e.publishNow}
          </Button>
        </div>
        <div className={campaigns.schedule}>
          <Field label={e.scheduleAt} type="datetime-local" value={at} onChange={(ev) => setAt(ev.target.value)} error={fieldError("scheduled_at")} />
          <Button type="button" variant="secondary" onClick={() => publish(new Date(at).toISOString())} disabled={pending || !ready || !at}>
            {e.schedule}
          </Button>
        </div>
      </form>
    </main>
  );
}
