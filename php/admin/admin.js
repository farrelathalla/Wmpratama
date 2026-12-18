// WMP admin: shrink photos in the browser before upload (fast on mobile data, and under the
// server's upload limit), confirmations, and a warning before leaving unsaved texts.
(() => {
  const MAX = 2400;

  async function shrink(file) {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type) || typeof createImageBitmap !== "function") return file;
    try {
      const bmp = await createImageBitmap(file, { imageOrientation: "from-image" });
      const scale = Math.min(1, MAX / Math.max(bmp.width, bmp.height));
      if (scale === 1 && file.size < 1.5 * 1024 * 1024) return file;
      const canvas = document.createElement("canvas");
      canvas.width = Math.round(bmp.width * scale);
      canvas.height = Math.round(bmp.height * scale);
      canvas.getContext("2d").drawImage(bmp, 0, 0, canvas.width, canvas.height);
      const type = file.type === "image/png" ? "image/webp" : "image/jpeg";
      const blob = await new Promise((r) => canvas.toBlob(r, type, 0.9));
      if (!blob || blob.size >= file.size) return file;
      const name = file.name.replace(/\.[^.]+$/, "") + (type === "image/webp" ? ".webp" : ".jpg");
      return new File([blob], name, { type });
    } catch {
      return file;
    }
  }

  async function shrinkInputs(form) {
    for (const input of form.querySelectorAll('input[type="file"]')) {
      if (!input.files.length) continue;
      const dt = new DataTransfer();
      for (const f of input.files) dt.items.add(await shrink(f));
      input.files = dt.files;
    }
  }

  document.addEventListener("submit", async (e) => {
    const form = e.target;
    if (form.dataset.confirm && !confirm(form.dataset.confirm)) return e.preventDefault();
    if (form.dataset.prompt) {
      const v = prompt(form.dataset.prompt);
      if (!v) return e.preventDefault();
      form.querySelector(`[name="${form.dataset.promptField}"]`).value = v;
    }
    if (form.dataset.dirtyGuard !== undefined) window.__dirty = false;
    if (form.enctype === "multipart/form-data" && !form.dataset.shrunk) {
      e.preventDefault();
      form.classList.add("is-busy");
      form.querySelectorAll("button, .btn").forEach((b) => b.setAttribute("aria-disabled", "true"));
      await shrinkInputs(form);
      form.dataset.shrunk = "1";
      form.submit();
    }
  });

  document.addEventListener("change", (e) => {
    const el = e.target;
    if (el.matches("input[type=file][data-autosubmit]") && el.files.length) el.form.requestSubmit();
  });

  document.addEventListener("input", (e) => {
    if (e.target.closest("form[data-dirty-guard]")) window.__dirty = true;
  });
  window.addEventListener("beforeunload", (e) => {
    if (window.__dirty) e.preventDefault();
  });
})();
