"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { UserPlus } from "lucide-react";
import { CustomerFormFields, customerFieldErrors, type CustomerErrors, type CustomerValues } from "@/components/customers/customer-form-fields";
import { DuplicatePrompt, duplicateMatches } from "@/components/customers/duplicate-prompt";
import { PhotoField } from "@/components/shared/photo-field";
import { useToast } from "@/components/shared/toast";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { createCustomer, setCustomerPhoto, useCustomerMutation, type CustomerInput } from "@/lib/api/customers";
import { ApiError } from "@/lib/api/errors";
import type { Customer, DuplicateMatch } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";

const BLANK: CustomerValues = { name: "", phone: "", email: "", notes: "" };

/**
 * Registers a customer. By default it then opens their page; with
 * `onCreated` (opening a visit) it hands the new customer back instead.
 */
export function AddCustomerDialog({ basePath, onCreated }: { basePath: string; onCreated?: (customer: Customer) => void }) {
  const auth = useAuth();
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [values, setValues] = useState<CustomerValues>(BLANK);
  const [errors, setErrors] = useState<CustomerErrors>({});
  const [failure, setFailure] = useState<string | null>(null);
  const [duplicate, setDuplicate] = useState<{ message: string; matches: DuplicateMatch[] } | null>(null);
  const [photo, setPhoto] = useState<File | null>(null);
  const [photoError, setPhotoError] = useState<string | null>(null);
  const toast = useToast();
  const create = useCustomerMutation(async (body: CustomerInput) => {
    const customer = await createCustomer(body);

    if (!photo) {
      return customer;
    }

    try {
      return await setCustomerPhoto(customer.id, photo);
    } catch {
      toast(`${customer.name} added. The photo was not saved; add it from their profile.`);

      return customer;
    }
  });
  const showContact = auth.can("customer.view_contact");

  async function save(confirmDuplicate: boolean) {
    setFailure(null);

    if (values.name.trim() === "") {
      setErrors({ name: "Enter the customer's name." });

      return;
    }

    setErrors({});
    const body: CustomerInput = {
      name: values.name.trim(),
      notes: values.notes.trim() || null,
      ...(showContact ? { phone: values.phone.trim() || null, email: values.email.trim() || null } : {}),
      confirm_duplicate: confirmDuplicate,
    };

    try {
      const customer = await create.mutateAsync(body);
      setOpen(false);

      if (onCreated) {
        onCreated(customer);
      } else {
        router.push(`${basePath}edit/?id=${customer.id}`);
      }
    } catch (error) {
      const matches = duplicateMatches(error);

      if (matches !== null && error instanceof ApiError) {
        setDuplicate({ message: error.message, matches });
      } else if (error instanceof ApiError && Object.keys(error.fields).length > 0) {
        setErrors(customerFieldErrors(error.fields));
      } else {
        setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
      }
    }
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);

        if (next) {
          setValues(BLANK);
          setErrors({});
          setFailure(null);
          setDuplicate(null);
          setPhoto(null);
          setPhotoError(null);
        }
      }}
    >
      <DialogTrigger render={<Button type="button" variant={onCreated ? "outline" : "default"} />}>
        <UserPlus aria-hidden />
        Add customer
      </DialogTrigger>
      <DialogContent>
        <DialogTitle>Add customer</DialogTitle>
        <DialogDescription>Only the name is needed. A phone number lets you find them quickly next time.</DialogDescription>
        <form
          noValidate
          className="mt-4 space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            void save(false);
          }}
        >
          {failure ? <Alert variant="destructive">{failure}</Alert> : null}
          <PhotoField file={photo} onChange={setPhoto} error={photoError} onError={setPhotoError} />
          <CustomerFormFields
            values={values}
            errors={errors}
            showContact={showContact}
            onChange={(next) => {
              setValues(next);

              if (next.phone !== values.phone) {
                setDuplicate(null);
              }
            }}
          />
          {duplicate ? <DuplicatePrompt {...duplicate} basePath={basePath} confirmLabel="Add anyway" busy={create.isPending} onConfirm={() => void save(true)} /> : null}
          <DialogFooter>
            <DialogClose render={<Button type="button" variant="outline" />}>Cancel</DialogClose>
            <Button type="submit" disabled={create.isPending || duplicate !== null}>
              {create.isPending ? "Adding..." : "Add customer"}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
