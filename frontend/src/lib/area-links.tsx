"use client";

import { createContext, useContext, type ReactNode } from "react";
import type { AreaKey } from "@/lib/api/types";

/**
 * Visits and invoices open in both the Front desk and the Admin area. Links
 * between them stay in the area the person is working in, so an owner who
 * opens a bill from Admin is not dropped into the Front desk menu.
 */
const AreaContext = createContext<AreaKey>("desk");

export function AreaProvider({ area, children }: { area: AreaKey; children: ReactNode }) {
  return <AreaContext.Provider value={area}>{children}</AreaContext.Provider>;
}

export function useArea(): AreaKey {
  return useContext(AreaContext);
}

export type AreaLinks = {
  visits: string;
  visit: (id: number) => string;
  invoices: string;
  invoice: (id: number) => string;
};

export function areaLinks(area: AreaKey): AreaLinks {
  if (area === "admin") {
    return {
      visits: "/admin/visits/",
      visit: (id) => `/admin/visit/?id=${id}`,
      invoices: "/admin/invoices/",
      invoice: (id) => `/admin/invoice/?id=${id}`,
    };
  }

  return {
    visits: "/desk/",
    visit: (id) => `/desk/visit/?id=${id}`,
    invoices: "/desk/invoices/",
    invoice: (id) => `/desk/invoice/?id=${id}`,
  };
}

export function useAreaLinks(): AreaLinks {
  return areaLinks(useArea());
}
