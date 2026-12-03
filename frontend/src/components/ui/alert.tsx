import type { ComponentProps } from "react";
import { cva, type VariantProps } from "class-variance-authority";
import { cn } from "cn";

const alertVariants = cva("rounded-xl border px-4 py-3 text-sm [&_strong]:font-semibold", {
  variants: {
    variant: {
      default: "bg-card",
      info: "border-[#cfdcf3] bg-info-soft text-info",
      success: "border-[#c3e3d1] bg-success-soft text-[#145f3b]",
      warning: "border-[#f3deb6] bg-[#fff4e2] text-[#6e4000]",
      destructive: "border-[#f5c9cc] bg-danger-soft text-[#8e1b23]",
    },
  },
  defaultVariants: { variant: "default" },
});

/**
 * An inline message. Errors and warnings are announced to screen readers.
 */
function Alert({ className, variant, ...props }: ComponentProps<"div"> & VariantProps<typeof alertVariants>) {
  const urgent = variant === "destructive" || variant === "warning";

  return <div data-slot="alert" role={urgent ? "alert" : "status"} className={cn(alertVariants({ variant }), className)} {...props} />;
}

export { Alert };
