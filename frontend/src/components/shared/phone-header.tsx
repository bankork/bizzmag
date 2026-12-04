"use client";

import { createContext, useContext, type ReactNode } from "react";
import { createPortal } from "react-dom";

/**
 * On staff phones each page puts its own figures and switches in the dark
 * header (the bizzmag design): Today's counts, My work's period and totals,
 * My performance's month and headline number. The frame owns the header;
 * a page sends what goes inside it through this slot.
 */
const PhoneHeaderSlot = createContext<HTMLElement | null>(null);

export const PhoneHeaderSlotProvider = PhoneHeaderSlot.Provider;

export function PhoneHeader({ children }: { children: ReactNode }) {
  const slot = useContext(PhoneHeaderSlot);

  return slot ? createPortal(children, slot) : null;
}
