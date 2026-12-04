"use client";

import Link from "next/link";
import { useMemo, useState } from "react";
import { BookOpen, Plus, Search } from "lucide-react";
import { cn } from "cn";
import { CategoryManager } from "@/components/catalogue/category-manager";
import { describePrice, describeSplit } from "@/components/catalogue/catalogue-format";
import { categoryTint, ItemThumb } from "@/components/catalogue/item-thumb";
import { Pager } from "@/components/shared/data-table";
import { EmptyState, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { Alert } from "@/components/ui/alert";
import { buttonVariants } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Switch } from "@/components/ui/switch";
import { setItemActive, useCatalogueItems, useCatalogueMutation, useCategories } from "@/lib/api/catalogue";
import type { CatalogueItem, ItemType } from "@/lib/api/types";


/**
 * Admin › Catalogue (the bizzmag design): categories on the left in the
 * order the visit form shows them, and their services or products beside
 * them with price, how credit is shared, and whether each is on the menu.
 */
export function CatalogueList() {
  const [type, setType] = useState<ItemType>("service");
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [search, setSearch] = useState("");
  const [showHidden, setShowHidden] = useState(false);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const categories = useCategories();
  const items = useCatalogueItems();

  const typeCategories = useMemo(() => (categories.data ?? []).filter((category) => category.type === type).sort((a, b) => a.sort_order - b.sort_order), [categories.data, type]);
  const visibleCategories = typeCategories.filter((category) => showHidden || category.is_active);
  const order = new Map(typeCategories.map((category, index) => [category.id, index]));
  const names = new Map(typeCategories.map((category) => [category.id, category.name]));
  const term = search.trim().toLowerCase();
  const ofType = (items.data ?? []).filter((item) => item.type === type && order.has(item.category_id));
  const rows = ofType
    .filter((item) => (showHidden || item.is_active) && (categoryId === null || item.category_id === categoryId))
    .filter((item) => term === "" || item.name.toLowerCase().includes(term) || (item.variants ?? []).some((variant) => variant.name.toLowerCase().includes(term)))
    .sort((a, b) => (order.get(a.category_id) ?? 0) - (order.get(b.category_id) ?? 0) || a.sort_order - b.sort_order);
  const last = Math.max(1, Math.ceil(rows.length / perPage));
  const current = Math.min(page, last);
  const shown = rows.slice((current - 1) * perPage, current * perPage);
  const error = categories.error ?? items.error;
  const count = (kind: ItemType) => (items.data ?? []).filter((item) => item.type === kind && (showHidden || item.is_active)).length;

  return (
    <div className="flex flex-col gap-[22px]">
      {error ? <Alert variant="destructive">{error.message}</Alert> : null}

      <div className="flex flex-wrap items-start gap-5">
        <aside aria-label="Categories" className="flex min-w-0 flex-[1_1_240px] flex-col gap-1 rounded-[18px] border bg-card p-3 lg:max-w-[280px]">
          <div className="flex items-center justify-between gap-2 px-2 pt-1.5 pb-2.5">
            <h2 className="font-heading text-[15px] font-bold">Categories</h2>
            <CategoryManager type={type} categories={typeCategories} />
          </div>
          <CategoryButton name="All" count={ofType.filter((item) => showHidden || item.is_active).length} current={categoryId === null} dot="#d9cde2" onPick={() => setCategoryId(null)} />
          {categories.isPending ? <Skeleton className="h-40" /> : null}
          {visibleCategories.map((category, index) => (
            <CategoryButton
              key={category.id}
              name={category.is_active ? category.name : `${category.name} (hidden)`}
              count={ofType.filter((item) => item.category_id === category.id && (showHidden || item.is_active)).length}
              current={categoryId === category.id}
              dot={categoryTint(order.get(category.id) ?? index)}
              onPick={() => {
                setCategoryId(category.id);
                setPage(1);
              }}
            />
          ))}
          {!categories.isPending && typeCategories.length === 0 ? <p className="px-2 py-3 text-[13px] text-muted-foreground">No categories yet. Add one with Categories.</p> : null}
          <p className="px-2 pt-2 text-xs text-muted-foreground">Order here is the order on the visit form.</p>
        </aside>

        <section aria-label="Items" className="min-w-0 flex-[999_1_560px] overflow-hidden rounded-[18px] border bg-card">
          <div className="flex flex-wrap items-center justify-between gap-3 px-5">
            <UnderlineTabs label="Type">
              {(
                [
                  ["service", "Services"],
                  ["product", "Products"],
                ] as const
              ).map(([value, label]) => (
                <UnderlineTab
                  key={value}
                  active={type === value}
                  count={items.data ? count(value) : undefined}
                  onClick={() => {
                    setType(value);
                    setCategoryId(null);
                    setPage(1);
                  }}
                >
                  {label}
                </UnderlineTab>
              ))}
            </UnderlineTabs>
            <Link href={`/admin/catalogue/edit/?new=${type}`} className={cn(buttonVariants({ size: "sm" }), typeCategories.length === 0 && "pointer-events-none opacity-50")} aria-disabled={typeCategories.length === 0}>
              <Plus aria-hidden />
              {type === "service" ? "Add service" : "Add product"}
            </Link>
          </div>

          <div className="flex flex-wrap items-center gap-2.5 border-t border-[#f3eff6] px-5 py-4">
            <div className="relative min-w-[200px] flex-1">
              <label htmlFor="catalogue-search" className="sr-only">
                Search the catalogue
              </label>
              <Search className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
              <Input
                id="catalogue-search"
                placeholder="Search by name or variant"
                value={search}
                onChange={(event) => {
                  setSearch(event.target.value);
                  setPage(1);
                }}
                className="h-[42px] pl-10"
              />
            </div>
            <label className="flex items-center gap-2 text-[13px] whitespace-nowrap text-[#3d3342]">
              <Switch checked={showHidden} onCheckedChange={setShowHidden} aria-label="Show hidden" />
              Show hidden
            </label>
          </div>

          {items.isPending ? (
            <div className="flex flex-col gap-2 px-5 pb-5">
              {Array.from({ length: 6 }, (_, index) => (
                <Skeleton key={index} className="h-12" />
              ))}
            </div>
          ) : null}

          {items.data && shown.length === 0 ? (
            <div className="px-5 pb-5">
              <EmptyState icon={BookOpen} title={term ? "Nothing matches" : "Nothing in this category yet"}>
                {term ? "Try another name." : `Add a ${type} with the button above.`}
              </EmptyState>
            </div>
          ) : null}

          {shown.length > 0 ? (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[640px] text-sm" aria-label="Catalogue">
                <thead>
                  <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                    <th scope="col" className="py-3 pr-3 pl-5">
                      Name
                    </th>
                    <th scope="col" className="w-[190px] p-3">
                      Price
                    </th>
                    <th scope="col" className="w-[200px] p-3">
                      {type === "service" ? "Credit split" : "Tax"}
                    </th>
                    <th scope="col" className="w-[120px] py-3 pr-5 pl-3">
                      On the menu
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {shown.map((item) => (
                    <ItemRow key={item.id} item={item} category={names.get(item.category_id) ?? ""} tint={categoryTint(order.get(item.category_id) ?? 0)} />
                  ))}
                </tbody>
              </table>
            </div>
          ) : null}

          <div className="border-t px-5 py-3.5">
            <Pager
              pagination={rows.length > 0 ? { page: current, per_page: perPage, total: rows.length, last_page: last } : undefined}
              onPage={setPage}
              onPageSize={(size) => {
                setPerPage(size);
                setPage(1);
              }}
              noun={type}
            />
          </div>
        </section>
      </div>
    </div>
  );
}

function CategoryButton({ name, count, current, dot, onPick }: { name: string; count: number; current: boolean; dot: string; onPick: () => void }) {
  return (
    <button type="button" onClick={onPick} aria-current={current ? "true" : undefined} className={cn("flex items-center gap-2.5 rounded-[10px] px-2.5 py-2 text-left text-sm", current ? "bg-[#f3eef7] font-semibold text-[#3f1c60]" : "hover:bg-[#fbf8fd]")}>
      <span aria-hidden className="size-2.5 shrink-0 rounded-full" style={{ background: dot }} />
      <span className="min-w-0 flex-1 truncate">{name}</span>
      <span className="text-xs text-muted-foreground tabular-nums">{count}</span>
    </button>
  );
}

function ItemRow({ item, category, tint }: { item: CatalogueItem; category: string; tint: string }) {
  const toast = useToast();
  const toggle = useCatalogueMutation(async () => setItemActive(item.id, !item.is_active));
  const variants = item.variants?.length ?? 0;

  return (
    <tr className={cn("border-t border-[#f3eff6] hover:bg-[#fbf8fd]", !item.is_active && "opacity-70")}>
      <td className="py-[11px] pr-3 pl-5">
        <span className="flex items-center gap-3">
          <ItemThumb imageUrl={item.image_url} type={item.type} tint={tint} className="size-10 rounded-[11px]" iconClassName="size-[18px]" />
          <span className="min-w-0">
            <Link href={`/admin/catalogue/edit/?id=${item.id}`} className="block font-semibold hover:text-primary">
              {item.name}
            </Link>
            <span className="block text-xs text-muted-foreground">{category}</span>
          </span>
        </span>
      </td>
      <td className="p-3">
        <span className="block font-semibold tabular-nums">{describePrice(item)}</span>
        {variants > 0 ? <span className="block text-xs text-muted-foreground">{item.variants?.map((variant) => variant.name).join(", ")}</span> : null}
      </td>
      <td className="p-3">
        {item.type === "service" ? (
          <span className="rounded-full bg-[#f3eef7] px-2.5 py-0.5 text-xs font-semibold text-primary">{describeSplit(item)}</span>
        ) : (
          <span className="text-[13px] text-muted-foreground">{item.taxable ? "Taxed" : "Tax exempt"}</span>
        )}
      </td>
      <td className="py-3 pr-5 pl-3">
        <Switch
          checked={item.is_active}
          disabled={toggle.isPending}
          aria-label={`${item.name} on the menu`}
          onCheckedChange={async () => {
            await toggle.mutateAsync(undefined);
            toast(item.is_active ? `${item.name} taken off the menu` : `${item.name} is back on the menu`);
          }}
        />
      </td>
    </tr>
  );
}
