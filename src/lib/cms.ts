"use client";

import { useEffect, useState } from "react";

/** A photo added in the admin panel; php/cms/engine.php injects them as window.__WMP_CMS__. */
export type ExtraPhoto = { src: string; title: string };

declare global {
  interface Window {
    __WMP_CMS__?: { extra?: Record<string, ExtraPhoto[]> };
  }
}

/**
 * Photos the admin added to a page gallery (key "products/sp-mgt", "services/...", "gallery").
 * Empty during the static render and the first client render, so hydration matches the HTML.
 */
export function useExtraPhotos(key: string | undefined): ExtraPhoto[] {
  const [photos, setPhotos] = useState<ExtraPhoto[]>([]);
  useEffect(() => {
    if (key) setPhotos(window.__WMP_CMS__?.extra?.[key] ?? []);
  }, [key]);
  return photos;
}
