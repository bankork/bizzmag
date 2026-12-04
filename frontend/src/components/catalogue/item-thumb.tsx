"use client";

import { LocalImage } from "@/components/shared/local-image";
import type { CSSProperties } from "react";
import { Package, Scissors } from "lucide-react";
import type { ItemType } from "@/lib/api/types";
import { usePicture } from "@/lib/api/pictures";
import { cn } from "@/lib/utils";

/** Category colours, in the owner's category order (the bizzmag design). */
export const CATEGORY_TINTS = ["#5B2A86", "#B08AD0", "#17784A", "#D4AF5A", "#1F4A8F", "#8C6A1C", "#C2410C", "#3F1C60"];

export function categoryTint(index: number): string {
  return CATEGORY_TINTS[((index % CATEGORY_TINTS.length) + CATEGORY_TINTS.length) % CATEGORY_TINTS.length];
}

/**
 * The menu image of a service or product, or its type's icon on the
 * category's tint when it has none. Decorative: the name is beside it.
 */
export function ItemThumb({ imageUrl, type, tint, className, iconClassName, wash = false }: { imageUrl?: string | null; type: ItemType; tint: string; className?: string; iconClassName?: string; wash?: boolean }) {
  const picture = usePicture(imageUrl);
  const Icon = type === "product" ? Package : Scissors;
  const style: CSSProperties = picture ? {} : { color: tint, background: wash ? `linear-gradient(135deg, ${tint}1F, ${tint}0A), #FBF9FC` : `${tint}1A` };

  return (
    <span aria-hidden style={style} className={cn("flex shrink-0 items-center justify-center overflow-hidden", className)}>
      {picture ? <LocalImage src={picture} alt="" className="size-full object-cover" /> : <Icon className={cn("size-5", iconClassName)} />}
    </span>
  );
}
