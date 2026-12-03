import type { ComponentProps } from "react";
import { cn } from "cn";

/** A shimmering placeholder in the shape of what is loading (the design kit's skeleton). */
function Skeleton({ className, ...props }: ComponentProps<"div">) {
  return (
    <div
      data-slot="skeleton"
      aria-hidden
      className={cn("animate-shimmer rounded-lg bg-[linear-gradient(90deg,#f1ecf4_0,#e6deec_50%,#f1ecf4_100%)] bg-[length:480px_100%] motion-reduce:animate-none", className)}
      {...props}
    />
  );
}

export { Skeleton };
