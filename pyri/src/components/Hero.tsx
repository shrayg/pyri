import { useState } from 'react';

export function Hero() {
  const [email, setEmail] = useState('');

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    // TODO: wire to backend
  };

  return (
    <section className="relative bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] overflow-hidden border-b border-[var(--pyri-gray-light)]">
      <div className="max-w-7xl mx-auto px-6 pt-16 pb-24 md:pt-24 md:pb-32">
        <div className="grid md:grid-cols-2 gap-12 items-center">
          <div>
            <h1 className="text-4xl md:text-5xl lg:text-6xl font-semibold leading-[1.15] tracking-tight text-[var(--pyri-text-primary)] mb-6 opacity-0 animate-fade-in-up">
              Pages fly, notes pile up —<br />
              does it build <span className="text-[var(--pyri-primary)]">wisdom</span> or <span className="text-[var(--pyri-orange)]">clutter?</span>
            </h1>
            <p className="text-lg italic text-[var(--pyri-text-muted)] my-4 opacity-0 animate-fade-in-up stagger-1">
              "Reading is for understanding"
            </p>
            <p className="text-lg md:text-xl text-[var(--pyri-text-secondary)] max-w-xl mb-8 leading-relaxed opacity-0 animate-fade-in-up stagger-2">
              Pyri app turns every highlight and note into a living knowledge network you can search, revisit, and build on.
            </p>
            <form onSubmit={handleSubmit} className="opacity-0 animate-fade-in-up stagger-3">
              <div className="flex flex-col sm:flex-row gap-3 max-w-md">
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
              </div>
            </form>
          </div>
          <div className="flex justify-center md:justify-end opacity-0 animate-fade-in-up stagger-2">
            <div className="w-full max-w-md aspect-[4/3] rounded-xl overflow-hidden bg-[var(--pyri-bg-light)] border border-[var(--pyri-gray-light)] flex items-center justify-center">
              <span className="text-[var(--pyri-text-gray)] text-sm">Digital reading and note-taking</span>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
}
