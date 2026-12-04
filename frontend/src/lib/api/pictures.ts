"use client";

import { useQuery } from "@tanstack/react-query";
import { config } from "@/lib/config";

/**
 * Customer photos and menu images are private files behind the API. They
 * are fetched with the session cookie and shown from a local object URL.
 * Their API path changes with the picture, so each one is fetched once.
 */

export const PICTURE_TYPES = "image/jpeg,image/png,image/webp";

export const PICTURE_MAX_BYTES = 5 * 1024 * 1024;

/** A reason the file cannot be used as a picture, or null when it can. */
export function pictureProblem(file: File): string | null {
  if (!PICTURE_TYPES.split(",").includes(file.type)) {
    return "That file is not a JPG, PNG or WebP image.";
  }

  return file.size > PICTURE_MAX_BYTES ? "That image is over 5MB. Try a smaller one." : null;
}

/**
 * Fetches a picture and keeps it as an object URL for the session. Each
 * path is fetched once; the address changes when the picture does.
 */
async function fetchPicture(path: string): Promise<string> {
  const response = await fetch(`${config.apiUrl}/api/v1/${path}`, {
    credentials: "include",
    headers: { Accept: "image/*", "X-Requested-With": "XMLHttpRequest" },
  });

  if (!response.ok) {
    throw new Error("The picture could not be loaded.");
  }

  return URL.createObjectURL(await response.blob());
}

/** A local URL for a picture's API path, or null while loading or without one. */
export function usePicture(path: string | null | undefined): string | null {
  const picture = useQuery({
    queryKey: ["picture", path],
    queryFn: () => fetchPicture(path as string),
    enabled: Boolean(path),
    staleTime: Infinity,
    gcTime: Infinity,
    retry: false,
  });

  return path ? (picture.data ?? null) : null;
}

const previews = new WeakMap<File, string>();

/** A local preview of a chosen file. */
export function useFilePreview(file: File | null): string | null {
  if (!file) {
    return null;
  }

  let url = previews.get(file);

  if (url === undefined) {
    url = URL.createObjectURL(file);
    previews.set(file, url);
  }

  return url;
}
