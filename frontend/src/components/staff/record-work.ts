"use client";

import { useQueryClient } from "@tanstack/react-query";
import { ApiError } from "@/lib/api/errors";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import type { OrderItem } from "@/lib/api/types";
import { useVisitMutation, visitKeys, workRequests } from "@/lib/api/visits";
import { useAuth } from "@/lib/auth/auth-provider";
import { acceptsWork } from "@/lib/visits";

export type RecordOutcome = { ok: true } | { ok: false; tone: "info" | "destructive"; text: string };

/**
 * Recording and joining work from a phone, shared by Today's sheet and the
 * visit page. A tap that reaches the server twice is recorded once (the
 * idempotency key); if a colleague recorded the service a moment earlier,
 * the person is told and can join instead.
 */
export function useRecordWork() {
  const auth = useAuth();
  const queryClient = useQueryClient();
  const { key, reset } = useIdempotencyKey();
  const submit = useVisitMutation(workRequests.submit);
  const join = useVisitMutation(workRequests.join);
  const me = auth.me?.user;
  const myEmployeeId = me?.employee_profile?.is_active ? me.employee_profile.id : null;

  return {
    myEmployeeId,
    busy: submit.isPending || join.isPending,
    canRecord: (item: OrderItem, billed: boolean) => (acceptsWork(item) || (billed && item.status === "cancelled")) && !item.work && auth.can("execution.submit") && myEmployeeId !== null,
    canJoin: (item: OrderItem, billed: boolean) => !billed && item.work?.status === "confirmed" && !item.work.includes_me && auth.can("execution.join"),
    async record(item: OrderItem, colleagueIds: number[] = []): Promise<RecordOutcome> {
      try {
        await submit.mutateAsync({ itemId: item.id, colleagueIds, key });
        reset();

        return { ok: true };
      } catch (error) {
        if (error instanceof ApiError && error.code === "EXECUTION_EXISTS") {
          reset();
          void queryClient.invalidateQueries({ queryKey: visitKeys.all });

          return { ok: false, tone: "info", text: error.data.can_join ? "Someone has just recorded this. You can join them." : "Someone has just recorded this, and you are already on it." };
        }

        return { ok: false, tone: "destructive", text: error instanceof ApiError ? error.message : "Not saved. Check your connection and tap again; it will only be recorded once." };
      }
    },
    async join(item: OrderItem): Promise<RecordOutcome> {
      if (!item.work) {
        return { ok: false, tone: "destructive", text: "There is nothing to join yet." };
      }

      try {
        await join.mutateAsync({ executionId: item.work.id });

        return { ok: true };
      } catch (error) {
        return { ok: false, tone: "destructive", text: error instanceof ApiError ? error.message : "Something went wrong. Please try again." };
      }
    },
  };
}

/** "You", "You and Blessing", "Hauwa, Blessing and you". First names only. */
export function peopleOn(item: OrderItem): string {
  const work = item.work;

  if (!work) {
    return item.assigned_to_me ? "Assigned to you" : item.assigned.length > 0 ? `Assigned to ${item.assigned.map((person) => person.name).join(", ")}` : "Not assigned";
  }

  const names = work.contributors.map((person) => person.name.split(/\s+/)[0]);

  return work.includes_me ? (names.length === 1 ? "Recorded by you" : `You and ${names.length - 1} ${names.length === 2 ? "other" : "others"}`) : `Recorded by ${work.submitted_by.name}`;
}
