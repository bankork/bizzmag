"use client";

import { useState } from "react";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useTimeline } from "@/lib/api/payments";
import { formatDateTime } from "@/lib/format";

/**
 * Everything that happened on a visit, oldest first (FR-AUD-010): who did
 * what, when, and the reason they gave. Loaded when opened.
 */
export function VisitHistory({
  orderId,
  embedded = false,
}: {
  orderId: number;
  embedded?: boolean;
}) {
  const [open, setOpen] = useState(embedded);
  const timeline = useTimeline(orderId, open);

  if (embedded) {
    return <Timeline timeline={timeline} />;
  }

  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between gap-2">
        <CardTitle>History</CardTitle>
        <Button
          type="button"
          variant="outline"
          size="sm"
          aria-expanded={open}
          onClick={() => setOpen((value) => !value)}
        >
          {open ? "Hide" : "Show every step"}
        </Button>
      </CardHeader>
      {open ? (
        <CardContent>
          <Timeline timeline={timeline} />
        </CardContent>
      ) : null}
    </Card>
  );
}

function Timeline({ timeline }: { timeline: ReturnType<typeof useTimeline> }) {
  return (
    <>
      {timeline.isPending ? <Skeleton className="h-32 w-full" /> : null}
      {timeline.isError ? (
        <Alert variant="destructive">{timeline.error.message}</Alert>
      ) : null}
      {timeline.data ? (
        <ol className="space-y-3 border-l pl-4" aria-label="Visit history">
          {timeline.data.map((event) => (
            <li key={event.id} className="relative text-sm">
              <span
                className="absolute -left-[21px] top-1.5 size-2.5 rounded-full border-2 border-background bg-primary"
                aria-hidden
              />
              <p>
                <span className="font-medium">{event.label}</span>
                {event.detail ? (
                  <span className="tabular-nums">: {event.detail}</span>
                ) : null}
                {event.sod_exempt ? (
                  <Badge variant="warning" className="ml-2">
                    Owner override
                  </Badge>
                ) : null}
              </p>
              <p className="text-xs text-muted-foreground">
                {event.actor ?? "System"}
                {event.at ? `, ${formatDateTime(event.at)}` : ""}
              </p>
              {event.reason ? (
                <p className="text-xs text-muted-foreground">
                  Reason: {event.reason}
                </p>
              ) : null}
            </li>
          ))}
        </ol>
      ) : null}
    </>
  );
}
