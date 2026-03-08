import { useState, useEffect } from 'react';

export function CookieBanner() {
  const [visible, setVisible] = useState(true);
  const [mounted, setMounted] = useState(false);
  const [exiting, setExiting] = useState(false);

  useEffect(() => {
    setMounted(true);
  }, []);

  const dismiss = () => setExiting(true);

  useEffect(() => {
    if (!exiting) return;
    const t = setTimeout(() => setVisible(false), 350);
    return () => clearTimeout(t);
  }, [exiting]);

  if (!visible) return null;

  return (
    <div
      className={`fixed bottom-0 left-0 right-0 z-[100] bg-[var(--pyri-bg-white)] border-t border-[var(--pyri-gray-light)] rounded-t-2xl shadow-[var(--pyri-shadow-hover)] p-6 max-w-4xl mx-4 md:mx-auto mb-4 transition-transform duration-300 ease-out ${
        mounted && !exiting ? 'translate-y-0' : 'translate-y-full'
      }`}
      role="dialog"
      aria-label="Cookie consent"
    >
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <p className="text-sm text-[var(--pyri-text-secondary)]">
          This website uses cookies and similar technologies to ensure functionality, evaluate website usage, and to serve marketing content. Visit our{' '}
          <a href="#" className="underline text-[var(--pyri-primary)] hover:no-underline transition-opacity">Cookie Policy</a>
          {' '}and{' '}
          <a href="#" className="underline text-[var(--pyri-primary)] hover:no-underline transition-opacity">Privacy Policy</a>
          {' '}for more information.
        </p>
        <div className="flex flex-wrap gap-3 shrink-0">
          <button
            type="button"
            onClick={dismiss}
            className="px-4 py-2 rounded border border-[var(--pyri-gray-light)] text-[var(--pyri-text-primary)] text-sm font-medium hover:bg-[var(--pyri-bg-hover)] transition-all duration-200"
          >
            Cookie Preferences
          </button>
          <button
            type="button"
            onClick={dismiss}
            className="px-4 py-2 rounded border border-[var(--pyri-gray-light)] text-[var(--pyri-text-primary)] text-sm font-medium hover:bg-[var(--pyri-bg-hover)] transition-all duration-200"
          >
            Reject Cookies
          </button>
          <button
            type="button"
            onClick={dismiss}
            className="px-4 py-2 rounded bg-[var(--pyri-primary)] text-white text-sm font-medium hover:bg-[var(--pyri-primary-hover)] transition-all duration-200"
          >
            Accept Cookies
          </button>
        </div>
      </div>
      <button
        type="button"
        onClick={dismiss}
        className="absolute top-4 right-4 text-[var(--pyri-text-gray)] hover:text-[var(--pyri-text-primary)] p-1 transition-colors duration-200"
        aria-label="Close"
      >
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
          <line x1="18" y1="6" x2="6" y2="18" />
          <line x1="6" y1="6" x2="18" y2="18" />
        </svg>
      </button>
    </div>
  );
}
