"use client";

import { useState } from "react";
import { Download, Upload } from "lucide-react";
import { DataTable, Pager, usePaging, type Column } from "@/components/shared/data-table";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { ApiError } from "@/lib/api/errors";
import { importRequests, importTemplate, saveBlob, useImportMutation, useImportRows, useImports } from "@/lib/api/reporting";
import type { ImportBatch, ImportRow, ImportType } from "@/lib/api/types";
import { formatDateTime } from "@/lib/format";

const TYPES: { value: ImportType; label: string; about: string }[] = [
  { value: "catalogue", label: "Price list", about: "Services and products with their categories, prices, variants and credit split." },
  { value: "customers", label: "Customers", about: "Name, and phone, email and notes when you have them." },
];

const STATUS: Record<ImportBatch["status"], { label: string; variant: "muted" | "success" | "warning" }> = {
  checked: { label: "Checked, not imported", variant: "warning" },
  imported: { label: "Imported", variant: "success" },
  failed: { label: "Failed, nothing kept", variant: "warning" },
  discarded: { label: "Discarded", variant: "muted" },
};

/**
 * Admin › Imports (SRS §4.21): upload a CSV or Excel file made from the
 * template; every row is checked and nothing is saved until the owner looks
 * at the result and imports it, all rows or none.
 */
export function ImportsView() {
  const [type, setType] = useState<ImportType>("catalogue");
  const [file, setFile] = useState<File | null>(null);
  const [checked, setChecked] = useState<ImportBatch | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const upload = useImportMutation(importRequests.upload);
  const historyPaging = usePaging(10);
  const history = useImports(historyPaging.query);

  async function check() {
    if (!file) {
      return;
    }

    setFailure(null);
    setChecked(null);

    try {
      setChecked(await upload.mutateAsync({ type, file }));
    } catch (error) {
      setFailure(error instanceof ApiError ? (error.fieldMessage("file") ?? error.message) : "The file could not be checked. Please try again.");
    }
  }

  async function template(format: "csv" | "xlsx") {
    try {
      const download = await importTemplate(type, format);
      saveBlob(download.blob, download.name);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "The template could not be downloaded.");
    }
  }

  return (
    <div className="space-y-6">
      <Card>
        <CardHeader>
          <CardTitle>Import a file</CardTitle>
          <CardDescription>Download the template, copy your rows into it, and upload it here. Nothing is saved until you check the result and press Import.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          <fieldset className="space-y-2">
            <legend className="text-sm font-medium">What are you importing?</legend>
            <div className="grid gap-2 sm:grid-cols-2">
              {TYPES.map((option) => (
                <label key={option.value} className="flex cursor-pointer flex-col rounded-lg border p-3 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary/5">
                  <span className="flex items-center gap-2 font-medium">
                    <input
                      type="radio"
                      name="import-type"
                      checked={type === option.value}
                      onChange={() => {
                        setType(option.value);
                        setChecked(null);
                      }}
                    />
                    {option.label}
                  </span>
                  <span className="text-muted-foreground">{option.about}</span>
                </label>
              ))}
            </div>
          </fieldset>
          <div className="flex flex-wrap gap-2">
            <Button type="button" variant="outline" size="sm" onClick={() => void template("xlsx")}>
              <Download className="size-4" aria-hidden />
              Excel template
            </Button>
            <Button type="button" variant="outline" size="sm" onClick={() => void template("csv")}>
              <Download className="size-4" aria-hidden />
              CSV template
            </Button>
          </div>
          <div className="space-y-1.5">
            <label htmlFor="import-file" className="text-sm font-medium">
              File (CSV or Excel, up to 5 MB)
            </label>
            <input
              id="import-file"
              type="file"
              accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
              className="block w-full text-sm file:mr-3 file:rounded-md file:border file:bg-background file:px-3 file:py-1.5"
              onChange={(event) => {
                setFile(event.target.files?.[0] ?? null);
                setChecked(null);
              }}
            />
          </div>
          {failure ? <Alert variant="destructive">{failure}</Alert> : null}
          <Button type="button" disabled={!file || upload.isPending} onClick={() => void check()}>
            {upload.isPending ? "Checking..." : "Check file"}
          </Button>
        </CardContent>
      </Card>

      {checked ? <CheckResult key={checked.id} batch={checked} onDone={setChecked} /> : null}

      <section className="flex flex-col gap-3" aria-labelledby="import-history">
        <h2 id="import-history" className="font-heading text-lg font-bold">
          Import history
        </h2>
        <DataTable
          label="Import history"
          columns={HISTORY_COLUMNS}
          rows={history.data?.items}
          rowKey={(batch) => batch.id}
          loading={history.isPending || history.isPlaceholderData}
          empty={{ icon: Upload, title: "No imports yet", body: "Files you check and import show here." }}
          footer={<Pager pagination={history.data?.pagination} onPage={historyPaging.onPage} onPageSize={historyPaging.onPageSize} noun="import" />}
        />
      </section>
    </div>
  );
}

function CheckResult({ batch, onDone }: { batch: ImportBatch; onDone: (batch: ImportBatch) => void }) {
  const rowPaging = usePaging(50);
  const rows = useImportRows(batch.id, undefined, rowPaging.query);
  const commit = useImportMutation(importRequests.commit);
  const discard = useImportMutation(importRequests.discard);
  const [createDuplicates, setCreateDuplicates] = useState(false);
  const open = batch.status === "checked";
  const toCreate = batch.valid_rows + (createDuplicates && batch.type === "customers" ? batch.duplicate_rows : 0);
  // The server lists rows with errors first, then likely duplicates.
  const problems = (rows.data?.items ?? []).filter((row) => row.outcome === "invalid" || row.outcome === "duplicate");

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex flex-wrap items-center gap-2">
          {batch.file_name} <Badge variant={STATUS[batch.status].variant}>{STATUS[batch.status].label}</Badge>
        </CardTitle>
        <CardDescription>
          {batch.total_rows} rows: {batch.valid_rows} ready, {batch.invalid_rows} with errors, {batch.duplicate_rows} likely duplicates.
          {batch.status === "imported" ? ` ${batch.created_count} created, ${batch.skipped_count} skipped.` : ""}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {batch.invalid_rows > 0 && open ? <Alert variant="warning">Fix the rows with errors in your file and upload it again. Nothing has been saved.</Alert> : null}
        {rows.isPending ? <Skeleton className="h-24 w-full" /> : null}
        {problems.length > 0 ? (
          <div className="overflow-hidden rounded-[14px] border">
            <ul className="divide-y text-sm" aria-label="Rows to look at">
              {problems.map((row) => (
                <ProblemRow key={row.row_no} row={row} />
              ))}
            </ul>
            {(rows.data?.pagination?.last_page ?? 1) > 1 ? (
              <div className="border-t px-4 py-3">
                <Pager pagination={rows.data?.pagination} onPage={rowPaging.onPage} onPageSize={rowPaging.onPageSize} noun="row" />
              </div>
            ) : null}
          </div>
        ) : null}

        {open && batch.invalid_rows === 0 && batch.duplicate_rows > 0 ? (
          batch.type === "customers" ? (
            <fieldset className="space-y-1 text-sm">
              <legend className="font-medium">Likely duplicates (same phone number)</legend>
              <label className="flex items-center gap-2">
                <input type="radio" name="duplicates" checked={!createDuplicates} onChange={() => setCreateDuplicates(false)} /> Skip them
              </label>
              <label className="flex items-center gap-2">
                <input type="radio" name="duplicates" checked={createDuplicates} onChange={() => setCreateDuplicates(true)} /> Create them anyway (for example two people sharing a phone)
              </label>
            </fieldset>
          ) : (
            <p className="text-sm text-muted-foreground">Items already on the price list are skipped. Change their prices on the Catalogue screen.</p>
          )
        ) : null}

        {open ? (
          <div className="flex flex-wrap gap-2">
            {batch.invalid_rows === 0 ? (
              <ConfirmDialog
                trigger={`Import ${toCreate} row${toCreate === 1 ? "" : "s"}`}
                triggerVariant="default"
                title={`Import ${toCreate} row${toCreate === 1 ? "" : "s"}?`}
                description="Every row is saved, or none is if something goes wrong. Each record is added to the audit log."
                confirmLabel="Import"
                onConfirm={async () => onDone(await commit.mutateAsync({ id: batch.id, createDuplicates }))}
              />
            ) : null}
            <ConfirmDialog
              trigger="Discard"
              title="Discard this file?"
              description="Nothing from it is saved. It stays in the history as discarded."
              confirmLabel="Discard"
              onConfirm={async () => onDone(await discard.mutateAsync({ id: batch.id }))}
            />
          </div>
        ) : null}
      </CardContent>
    </Card>
  );
}

function ProblemRow({ row }: { row: ImportRow }) {
  const name = [row.values.name, row.values.variant].filter(Boolean).join(", ");

  return (
    <li className="space-y-0.5 p-2">
      <p>
        <span className="font-medium">Row {row.row_no}</span>
        {name ? <span className="text-muted-foreground">, {name}</span> : null}
        {row.outcome === "duplicate" ? <Badge variant="warning" className="ml-2">Duplicate</Badge> : null}
      </p>
      {row.outcome === "duplicate" ? <p className="text-muted-foreground">Same as {row.duplicate_of}.</p> : null}
      {Object.entries(row.errors).map(([field, messages]) => (
        <p key={field} className="text-destructive">
          {field}: {messages.join(" ")}
        </p>
      ))}
    </li>
  );
}

const HISTORY_COLUMNS: Column<ImportBatch>[] = [
  {
    key: "file",
    header: "File",
    cell: (batch) => (
      <span className="block">
        <span className="block font-semibold">{batch.file_name}</span>
        <span className="block text-xs text-muted-foreground">{batch.type_label}</span>
      </span>
    ),
  },
  {
    key: "rows",
    header: "Rows",
    cell: (batch) => (
      <span className="text-[13px]">
        {batch.total_rows} rows{batch.status === "imported" ? `. ${batch.created_count} created, ${batch.skipped_count} skipped` : ""}
      </span>
    ),
  },
  {
    key: "checked",
    header: "Checked",
    hideBelow: "md",
    cell: (batch) => (
      <span className="text-[13px]">
        {batch.checked_by}
        <span className="block text-xs text-muted-foreground">{formatDateTime(batch.checked_at)}</span>
      </span>
    ),
  },
  { key: "status", header: "Status", align: "right", cell: (batch) => <Badge variant={STATUS[batch.status].variant}>{STATUS[batch.status].label}</Badge> },
];
