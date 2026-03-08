export function TopBanner() {
  return (
    <a
      href="#"
      className="block bg-[var(--pyri-primary)] text-center py-3 px-4 text-sm text-white hover:opacity-95 transition-opacity duration-200 animate-slide-down"
    >
      We are open-sourcing Pyri GenAI Platform's agentic infrastructure layer.{' '}
      <span className="underline inline-flex items-center gap-1 font-medium">
        Try now <span aria-hidden>→</span>
      </span>
    </a>
  );
}
