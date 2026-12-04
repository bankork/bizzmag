import type { ComponentProps } from "react";

/**
 * A picture already in the browser (an object URL for a private picture
 * from the API, or a file being chosen). The static export has no image
 * optimiser, so a plain img is right here.
 */
export function LocalImage({ alt, ...props }: ComponentProps<"img"> & { alt: string }) {
  // eslint-disable-next-line @next/next/no-img-element -- object URLs cannot go through next/image in a static export
  return <img alt={alt} {...props} />;
}
