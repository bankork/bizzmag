"use client";

import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from "react";
import { Check } from "lucide-react";

type Toast = { id: number; message: string };

const ToastContext = createContext<(message: string) => void>(() => undefined);

/**
 * The short dark note after every save (the bizzmag design): a gold tick
 * and one sentence of what happened, gone after a few seconds. Read out
 * by screen readers as a status.
 */
export function ToastProvider({ children }: { children: ReactNode }) {
  const [toast, setToast] = useState<Toast | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const show = useCallback((message: string) => {
    setToast({ id: Date.now(), message });

    if (timer.current) {
      clearTimeout(timer.current);
    }

    timer.current = setTimeout(() => setToast(null), 3400);
  }, []);

  useEffect(() => () => (timer.current ? clearTimeout(timer.current) : undefined), []);

  return (
    <ToastContext.Provider value={show}>
      {children}
      <div aria-live="polite" role="status" className="pointer-events-none fixed inset-x-4 bottom-24 z-[60] flex justify-center sm:inset-x-auto sm:right-6 sm:bottom-6">
        {toast ? (
          <div key={toast.id} className="flex items-center gap-3 rounded-[14px] bg-sidebar py-3 pr-[18px] pl-3.5 text-white shadow-[0_20px_40px_-16px_rgba(30,14,38,0.6)] motion-safe:animate-[toast-in_0.25s_ease-out]">
            <span className="flex size-[26px] shrink-0 items-center justify-center rounded-full bg-gold text-[#1e0e26]">
              <Check className="size-3.5" strokeWidth={2.8} aria-hidden />
            </span>
            <span className="text-sm font-medium">{toast.message}</span>
          </div>
        ) : null}
      </div>
    </ToastContext.Provider>
  );
}

export function useToast() {
  return useContext(ToastContext);
}
