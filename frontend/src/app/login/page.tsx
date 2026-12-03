import type { Metadata } from "next";
import { LoginForm } from "@/components/auth/login-form";
import { BrandLayout } from "@/components/shared/brand-layout";

export const metadata: Metadata = { title: "Sign in" };

export default function LoginPage() {
  return (
    <BrandLayout>
      <div>
        <h1 className="font-heading text-[30px] font-extrabold tracking-tight">Sign in</h1>
        <p className="mt-1.5 text-muted-foreground">Use the email or phone number the salon gave you.</p>
      </div>
      <LoginForm />
    </BrandLayout>
  );
}
