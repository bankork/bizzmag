"use client";

import { useState } from "react";
import { FileText, Mail, MessageCircle } from "lucide-react";
import { FormField, describedBy } from "@/components/shared/form-field";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { ApiError } from "@/lib/api/errors";
import { documentRequests, fetchDocumentPdf } from "@/lib/api/payments";
import type { Delivery, DocumentType } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";

type DocumentActionsProps = {
  type: DocumentType;
  id: number;
  /** The number printed on it, for the file name: RCT-2026-00031 or INV-2026-00014-R2. */
  number: string;
  /** For an invoice, an earlier revision; the current one when left out. */
  revision?: number;
  customerEmail?: string | null;
  /** Hide WhatsApp and email, for example on a voided invoice. */
  printOnly?: boolean;
};

/**
 * Print, WhatsApp and email for one invoice or receipt (SRS §4.14). Shown
 * only with document.share.
 *
 * WhatsApp: on a phone that can share files, the PDF itself goes to the
 * share sheet (FR-RCT-005a). Elsewhere a link that expires after 7 days is
 * made and WhatsApp opens with it, addressed to the customer's number when
 * the salon has one (FR-RCT-005b, SEC-022).
 */
export function DocumentActions({ type, id, number, revision, customerEmail, printOnly = false }: DocumentActionsProps) {
  const auth = useAuth();
  const [busy, setBusy] = useState<"pdf" | "whatsapp" | null>(null);
  const [failure, setFailure] = useState<string | null>(null);

  if (!auth.can("document.share")) {
    return null;
  }

  const filename = `${number}.pdf`;

  async function openPdf() {
    setBusy("pdf");
    setFailure(null);
    const tab = window.open("", "_blank");

    try {
      const url = URL.createObjectURL(await fetchDocumentPdf(type, id, revision));

      if (tab) {
        tab.location.href = url;
      } else {
        download(url, filename);
      }
    } catch (error) {
      tab?.close();
      setFailure(error instanceof ApiError ? error.message : "The PDF could not be opened.");
    } finally {
      setBusy(null);
    }
  }

  async function whatsapp() {
    setBusy("whatsapp");
    setFailure(null);

    try {
      if (await shareFile(type, id, revision, filename)) {
        return;
      }

      const tab = window.open("", "_blank");
      const link = await documentRequests.shareLink({ type, id });

      if (tab) {
        tab.location.href = link.whatsapp_url;
      } else {
        window.location.href = link.whatsapp_url;
      }
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "WhatsApp could not be opened. Try the PDF instead.");
    } finally {
      setBusy(null);
    }
  }

  return (
    <span className="inline-flex flex-col gap-1">
      <span className="flex flex-wrap gap-1.5">
        <Button type="button" variant="outline" size="sm" disabled={busy !== null} onClick={() => void openPdf()}>
          <FileText className="size-3.5" aria-hidden />
          {busy === "pdf" ? "Preparing..." : "PDF to print"}
        </Button>
        {printOnly ? null : (
          <>
            <Button type="button" variant="outline" size="sm" disabled={busy !== null} onClick={() => void whatsapp()}>
              <MessageCircle className="size-3.5" aria-hidden />
              {busy === "whatsapp" ? "Opening..." : "WhatsApp"}
            </Button>
            <EmailDialog type={type} id={id} number={number} defaultEmail={customerEmail ?? ""} />
          </>
        )}
      </span>
      {failure ? <span className="text-xs text-destructive">{failure}</span> : null}
    </span>
  );
}

/**
 * Shares the PDF file itself where the device allows it. False when it
 * does not, so the caller falls back to a link.
 */
async function shareFile(type: DocumentType, id: number, revision: number | undefined, filename: string): Promise<boolean> {
  if (typeof navigator === "undefined" || typeof navigator.canShare !== "function" || typeof navigator.share !== "function") {
    return false;
  }

  const probe = new File([new Blob()], filename, { type: "application/pdf" });

  if (!navigator.canShare({ files: [probe] })) {
    return false;
  }

  const file = new File([await fetchDocumentPdf(type, id, revision)], filename, { type: "application/pdf" });

  try {
    await navigator.share({ files: [file], title: filename.replace(/\.pdf$/, "") });

    return true;
  } catch (error) {
    // The person closed the share sheet: nothing more to do.
    if (error instanceof DOMException && error.name === "AbortError") {
      return true;
    }

    return false;
  }
}

function download(url: string, filename: string) {
  const link = document.createElement("a");
  link.href = url;
  link.download = filename;
  link.click();
}

function EmailDialog({ type, id, number, defaultEmail }: { type: DocumentType; id: number; number: string; defaultEmail: string }) {
  const [open, setOpen] = useState(false);
  const [email, setEmail] = useState(defaultEmail);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const [delivery, setDelivery] = useState<Delivery | null>(null);
  const fieldId = `email-${type}-${id}`;

  async function send() {
    setBusy(true);
    setFailure(null);

    try {
      setDelivery(await documentRequests.email({ type, id, email: email.trim() }));
    } catch (error) {
      setFailure(error instanceof ApiError ? (error.fieldMessage("email") ?? error.message) : "The email could not be sent. Please try again.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);

        if (next) {
          setEmail(defaultEmail);
          setFailure(null);
          setDelivery(null);
        }
      }}
    >
      <DialogTrigger render={<Button type="button" variant="outline" size="sm" />}>
        <Mail className="size-3.5" aria-hidden />
        Email
      </DialogTrigger>
      <DialogContent>
        <DialogTitle>Email {number}</DialogTitle>
        <DialogDescription>The PDF goes to this address with a short message, nothing else.</DialogDescription>
        <div className="mt-4 space-y-3">
          <FormField id={fieldId} label="Email address" error={failure ?? undefined}>
            <Input id={fieldId} type="email" autoComplete="email" value={email} aria-invalid={failure !== null} aria-describedby={describedBy(fieldId, undefined, failure ?? undefined)} onChange={(event) => setEmail(event.target.value)} />
          </FormField>
          {delivery?.status === "sent" ? <Alert variant="success">Sent to {delivery.recipient}.</Alert> : null}
          {delivery?.status === "queued" ? <Alert variant="info">Queued for {delivery.recipient}. It goes out within a minute.</Alert> : null}
          {delivery?.status === "failed" ? <Alert variant="destructive">Not sent: {delivery.error ?? "the mail server refused it"}. Check the address, or share it on WhatsApp instead.</Alert> : null}
        </div>
        <DialogFooter>
          <DialogClose render={<Button type="button" variant="outline" />}>{delivery?.status === "sent" ? "Done" : "Back"}</DialogClose>
          {delivery?.status === "sent" ? null : (
            <Button type="button" disabled={busy || email.trim() === ""} onClick={() => void send()}>
              {busy ? "Sending..." : "Send"}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
