import { useState } from 'react';
import { useInView } from '../hooks/useInView';

export function CtaSection() {
  const [email, setEmail] = useState('');
  const { ref, isInView } = useInView();

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    // TODO: wire to backend
  };

  return (
    <section
      ref={ref as React.RefObject<HTMLElement>}
      id="cta"
      className="bg-[var(--pyri-bg-light)] text-[var(--pyri-text-primary)] py-16 md:py-20 border-t border-[var(--pyri-gray-light)]"
    >
      <div className="max-w-3xl mx-auto px-6 text-center">
        <div
          className={`rounded-2xl bg-[var(--pyri-primary)]/10 border border-[var(--pyri-primary)]/20 py-12 px-6 md:py-14 md:px-8 transition-all duration-700 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          <h2 className="text-2xl md:text-3xl font-bold text-[var(--pyri-primary)] mb-3">
            Ready to transform your reading?
          </h2>
          <p className="text-[var(--pyri-text-secondary)] mb-6">
            Start your journey with Pyri today.
          </p>
          <form onSubmit={handleSubmit} className="flex flex-col sm:flex-row gap-3 justify-center max-w-md mx-auto mb-6">
            <input
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="Enter your email address"
              required
              className="flex-1 min-w-0 px-4 py-3 rounded border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] placeholder:text-[var(--pyri-text-gray)] focus:outline-none focus:border-[var(--pyri-primary)]"
            />
            <button
              type="submit"
              className="px-5 py-3 rounded bg-[var(--pyri-primary)] text-white font-medium text-sm whitespace-nowrap hover:bg-[var(--pyri-primary-hover)] transition-colors"
            >
              Join the private beta
            </button>
          </form>
          <div className="flex flex-wrap justify-center gap-6 text-sm text-[var(--pyri-text-secondary)]">
            <span className="inline-flex items-center gap-1">
              <span className="text-[var(--pyri-primary)]" aria-hidden>✓</span> No spam, ever
            </span>
            <span className="inline-flex items-center gap-1">
              <span className="text-[var(--pyri-primary)]" aria-hidden>✓</span> Exclusive updates
            </span>
            <span className="inline-flex items-center gap-1">
              <span className="text-[var(--pyri-primary)]" aria-hidden>✓</span> Be first to try Pyri
            </span>
          </div>
        </div>
      </div>
    </section>
  );
}
