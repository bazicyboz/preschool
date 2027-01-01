"use client";

import QRCode from "qrcode";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, errorText, Notice, primary, quiet, secondary } from "@/components/kit";
import { api } from "@/lib/api";

type LinkInfo = { form: { id: string; public_key: string; is_active: boolean } | null; instagram_leads: number };

/** Settings › Instagram: the short enquiry link for the Instagram bio, with a QR code. */
export function EnquiryLinkCard() {
  const { t, locale, can } = useSession();
  const e = t.m.enq;
  const [info, setInfo] = useState<LinkInfo | null>(null);
  const [qr, setQr] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  useEffect(() => {
    api<{ data: LinkInfo }>("/enquiry-link").then((r) => setInfo(r.data)).catch((x) => setError(errorText(x, t.m.common.failed)));
  }, [t.m.common.failed]);
  const link = info?.form ? `${window.location.origin}/${locale}/enquire/?form=${info.form.public_key}&source=instagram` : "";
  const qrLink = info?.form ? `${window.location.origin}/${locale}/enquire/?form=${info.form.public_key}&source=qr` : "";
  useEffect(() => {
    if (!qrLink) return;
    let live = true;
    QRCode.toDataURL(qrLink, { width: 480, margin: 2, color: { dark: "#1f1d3a", light: "#ffffff" } }).then((url) => live && setQr(url)).catch(() => undefined);
    return () => { live = false; };
  }, [qrLink]);
  const make = () => api<{ data: LinkInfo }>("/enquiry-link", { method: "POST" }).then((r) => setInfo(r.data)).catch((x) => setError(errorText(x, t.m.common.failed)));
  const copy = () => navigator.clipboard.writeText(link).then(() => setMessage(e.copied)).catch(() => setMessage(link));
  return (
    <Card title={e.cardTitle}>
      <p className="mb-3 text-sm text-[#6b6985]">{e.cardLead}</p>
      <Notice error={error} message={message} />
      {info && !info.form && (can("crm.setting.update") ? <button type="button" onClick={make} className={primary}>{e.make}</button> : null)}
      {info?.form && (
        <div className="flex flex-col gap-3">
          <div className="flex flex-wrap items-center gap-2">
            <code dir="ltr" className="min-w-0 flex-1 break-all rounded-lg bg-[#f7f6fc] px-2.5 py-1.5 text-xs">{link}</code>
            <button type="button" onClick={copy} className={secondary}>{e.copy}</button>
            <a href={link} target="_blank" rel="noopener noreferrer" className={quiet}>{e.open}</a>
          </div>
          <div className="flex flex-wrap items-center gap-4">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            {qr && <img src={qr} alt="" className="size-28 rounded-xl border border-[#eceaf5] bg-white p-1" />}
            <div className="flex flex-col items-start gap-2">
              <p className="text-sm text-[#6b6985]">{e.qr}</p>
              {qr && <a href={qr} download="enquiry-qr-code.png" className={secondary}>{e.downloadQr}</a>}
            </div>
          </div>
          <p className="text-xs text-[#8a88a6]">{e.leadsSoFar.replace("{n}", String(info.instagram_leads))}</p>
        </div>
      )}
    </Card>
  );
}
