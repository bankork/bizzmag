"use client";

import { LocalImage } from "@/components/shared/local-image";
import { useId } from "react";
import { Camera, X } from "lucide-react";
import { pictureProblem, PICTURE_TYPES, useFilePreview } from "@/lib/api/pictures";

/**
 * An optional photo picked from the files or taken with the camera, shown
 * as a round preview. Checks type and size before anything is uploaded.
 */
export function PhotoField({ file, onChange, error, onError, note = "Ask first. JPG, PNG or WebP, up to 5MB." }: { file: File | null; onChange: (file: File | null) => void; error: string | null; onError: (problem: string | null) => void; note?: string }) {
  const id = useId();
  const preview = useFilePreview(file);

  return (
    <div className="flex items-center gap-3.5 rounded-[14px] border bg-[#faf8fc] p-3">
      <span className="flex size-[52px] shrink-0 items-center justify-center overflow-hidden rounded-full bg-[#f3eef7] text-primary">
        {preview ? <LocalImage src={preview} alt="Photo preview" className="size-full object-cover" /> : <Camera className="size-[22px]" aria-hidden />}
      </span>
      <div className="min-w-0 flex-1">
        <p className="text-[13px] font-semibold">
          Photo <span className="font-normal text-muted-foreground">(optional)</span>
        </p>
        <p className={error ? "mt-0.5 text-xs text-destructive" : "mt-0.5 text-xs text-muted-foreground"} role={error ? "alert" : undefined}>
          {error ?? note}
        </p>
      </div>
      <input
        id={id}
        type="file"
        accept={PICTURE_TYPES}
        capture="user"
        className="peer sr-only"
        onChange={(event) => {
          const next = event.target.files?.[0] ?? null;
          event.target.value = "";

          if (!next) {
            return;
          }

          const problem = pictureProblem(next);
          onError(problem);

          if (!problem) {
            onChange(next);
          }
        }}
      />
      <label htmlFor={id} className="inline-flex h-9 cursor-pointer items-center rounded-[10px] border border-input bg-card px-3 text-[13px] font-semibold text-[#3f1c60] hover:bg-muted peer-focus-visible:ring-2 peer-focus-visible:ring-ring">
        {file ? "Change" : "Add photo"}
      </label>
      {file ? (
        <button
          type="button"
          aria-label="Remove photo"
          onClick={() => {
            onChange(null);
            onError(null);
          }}
          className="inline-flex size-9 items-center justify-center rounded-[10px] border border-[#f0c9cc] bg-card text-[#a1202a] hover:bg-[#fdecec]"
        >
          <X className="size-4" aria-hidden />
        </button>
      ) : null}
    </div>
  );
}
