"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { Check, Eye, EyeOff } from "lucide-react";
import { cn } from "cn";
import { useForm, useWatch } from "react-hook-form";
import { z } from "zod";
import { describedBy, FormField } from "@/components/shared/form-field";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { apiFetch } from "@/lib/api/client";
import { ApiError } from "@/lib/api/errors";
import type { Me } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { AREAS } from "@/lib/auth/areas";
import { applyServerErrors } from "@/lib/forms";

const schema = z
  .object({
    current_password: z.string().min(1, "Enter your current password."),
    password: z.string().min(8, "Use at least 8 characters."),
    password_confirmation: z.string(),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ["password_confirmation"],
    message: "The two new passwords do not match.",
  });

type Values = z.infer<typeof schema>;

const FIELDS = [
  "current_password",
  "password",
  "password_confirmation",
] as const;

export function ChangePasswordForm({ forced }: { forced: boolean }) {
  const auth = useAuth();
  const router = useRouter();
  const [failure, setFailure] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      current_password: "",
      password: "",
      password_confirmation: "",
    },
  });
  const { errors, isSubmitting } = form.formState;
  const [show, setShow] = useState(false);
  const typed = useWatch({ control: form.control, name: "password" }) ?? "";
  const rules = passwordRules(typed);
  const score = rules.filter((rule) => rule.met).length;

  async function onSubmit(values: Values) {
    setFailure(null);
    setSaved(false);

    try {
      const me = (
        await apiFetch<Me>("me/password", { method: "PUT", body: values })
      ).data;
      auth.setMe(me);
      form.reset();

      if (forced) {
        router.replace(AREAS[me.home].href);
      } else {
        setSaved(true);
      }
    } catch (error) {
      if (error instanceof ApiError && error.code === "INCORRECT_PASSWORD") {
        form.setError("current_password", {
          type: "server",
          message: error.message,
        });

        return;
      }

      setFailure(applyServerErrors(error, form.setError, FIELDS));
    }
  }

  return (
    <form
      noValidate
      onSubmit={form.handleSubmit(onSubmit)}
      className="flex flex-col gap-4"
    >
      {failure ? <Alert variant="destructive">{failure}</Alert> : null}
      {saved ? (
        <Alert variant="success">
          Your password has been changed. Other devices have been signed out.
        </Alert>
      ) : null}

      <FormField
        id="current_password"
        label={forced ? "Temporary password" : "Current password"}
        error={errors.current_password?.message}
      >
        <Input
          id="current_password"
          type="password"
          autoComplete="current-password"
          aria-invalid={errors.current_password ? true : undefined}
          aria-describedby={describedBy(
            "current_password",
            undefined,
            errors.current_password?.message,
          )}
          {...form.register("current_password")}
        />
      </FormField>
      <div className="grid gap-4 sm:grid-cols-2">
        <FormField
          id="password"
          label="New password"
          hint="At least 8 characters. Avoid easy guesses like password123."
          error={errors.password?.message}
        >
          <div className="relative">
            <Input
              id="password"
              type={show ? "text" : "password"}
              autoComplete="new-password"
              className="pr-11"
              aria-invalid={errors.password ? true : undefined}
              aria-describedby={describedBy(
                "password",
                "hint",
                errors.password?.message,
              )}
              {...form.register("password")}
            />
            <button
              type="button"
              onClick={() => setShow(!show)}
              aria-label={show ? "Hide passwords" : "Show passwords"}
              className="absolute inset-y-0 right-1 flex w-10 items-center justify-center text-muted-foreground hover:text-primary"
            >
              {show ? (
                <EyeOff className="size-4" aria-hidden />
              ) : (
                <Eye className="size-4" aria-hidden />
              )}
            </button>
          </div>
        </FormField>
        <FormField
          id="password_confirmation"
          label="New password again"
          error={errors.password_confirmation?.message}
        >
          <Input
            id="password_confirmation"
            type={show ? "text" : "password"}
            autoComplete="new-password"
            aria-invalid={errors.password_confirmation ? true : undefined}
            aria-describedby={describedBy(
              "password_confirmation",
              undefined,
              errors.password_confirmation?.message,
            )}
            {...form.register("password_confirmation")}
          />
        </FormField>
      </div>
      <div className="flex flex-col gap-2">
        <div aria-hidden className="grid grid-cols-4 gap-1.5">
          {[0, 1, 2, 3].map((index) => (
            <span
              key={index}
              className={cn(
                "h-1.5 rounded-full",
                index < score
                  ? score <= 1
                    ? "bg-[#a1202a]"
                    : score === 2
                      ? "bg-warning"
                      : score === 3
                        ? "bg-gold"
                        : "bg-success"
                  : "bg-[#efe8f4]",
              )}
            />
          ))}
        </div>
        <p className="text-xs font-semibold text-[#3d3342]">
          Strength:{" "}
          {typed
            ? ["Too weak", "Weak", "Fair", "Good", "Strong"][score]
            : "Not set"}
        </p>
        <ul className="grid gap-1.5 text-xs sm:grid-cols-2">
          {rules.map((rule) => (
            <li
              key={rule.label}
              className={cn(
                "flex items-center gap-1.5",
                rule.met ? "text-success" : "text-muted-foreground",
              )}
            >
              <span
                className={cn(
                  "flex size-4 items-center justify-center rounded-full",
                  rule.met ? "bg-success-soft" : "bg-[#f1ecf4]",
                )}
              >
                {rule.met ? <Check className="size-3" aria-hidden /> : null}
              </span>
              {rule.label}
            </li>
          ))}
        </ul>
      </div>
      <Button type="submit" disabled={isSubmitting} className="self-start">
        {isSubmitting ? "Saving..." : "Change password"}
      </Button>
    </form>
  );
}

/** What makes a password hard to guess, as the person types. Advice only; the server decides. */
export function passwordRules(
  password: string,
): { label: string; met: boolean }[] {
  return [
    { label: "8 characters or more", met: password.length >= 8 },
    {
      label: "Upper and lower case letters",
      met: /[a-z]/.test(password) && /[A-Z]/.test(password),
    },
    { label: "At least one number", met: /\d/.test(password) },
    { label: "A symbol, like - or #", met: /[^A-Za-z0-9]/.test(password) },
  ];
}
