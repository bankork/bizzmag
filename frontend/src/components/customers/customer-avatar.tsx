"use client";

import { LocalImage } from "@/components/shared/local-image";
import { avatarTone } from "@/components/customers/customer-format";
import { initials } from "@/components/shared/kit";
import type { Customer } from "@/lib/api/types";
import { usePicture } from "@/lib/api/pictures";
import { cn } from "@/lib/utils";

/**
 * A customer's photo when they have one, else their initials on their
 * colour. Decorative: the name is always written beside it.
 */
export function CustomerAvatar({ customer, className }: { customer: Pick<Customer, "id" | "name" | "is_removed" | "photo_url">; className?: string }) {
  const photo = usePicture(customer.is_removed ? null : customer.photo_url);

  return (
    <span aria-hidden className={cn("flex shrink-0 items-center justify-center overflow-hidden", avatarTone(customer.id), className)}>
      {photo ? <LocalImage src={photo} alt="" className="size-full object-cover" /> : customer.is_removed ? "?" : initials(customer.name)}
    </span>
  );
}
