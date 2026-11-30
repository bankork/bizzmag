"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { fetchInvoicePdf } from "@/lib/api/billing";
import { ApiError } from "@/lib/api/errors";
import { useAuth } from "@/lib/auth/auth-provider";

/**
 * Opens the A4 invoice PDF in a new tab, where it can be printed or saved
 * (FR-INV-010). Shown only with document.share.
 */
export function InvoicePdfButton({ invoiceId, number }: { invoiceId: number; number: string }) {
  const auth = useAuth();
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  if (!auth.can("document.share")) {
    return null;
  }

  async function open() {
    setBusy(true);
    setFailure(null);
    const tab = window.open("", "_blank");

    try {
      const url = URL.createObjectURL(await fetchInvoicePdf(invoiceId));

      if (tab) {
        tab.location.href = url;
      } else {
        const link = document.createElement("a");
        link.href = url;
        link.download = `${number}.pdf`;
        link.click();
      }
    } catch (error) {
      tab?.close();
      setFailure(error instanceof ApiError ? error.message : "The PDF could not be opened.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <span className="inline-flex flex-col">
      <Button type="button" variant="outline" size="sm" disabled={busy} onClick={() => void open()}>
        {busy ? "Preparing..." : "PDF to print"}
      </Button>
      {failure ? <span className="text-xs text-destructive">{failure}</span> : null}
    </span>
  );
}
