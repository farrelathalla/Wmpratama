"use client";

import { useSearchParams } from "next/navigation";

/** Reading the search params makes the static export render the nearest <Suspense> in the browser only. */
export default function ClientOnly() {
  useSearchParams();
  return null;
}
