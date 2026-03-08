import { useInView } from '../hooks/useInView';

const leaderboardItem = {
  label: 'Leaderboards',
  title: 'SEAL Leaderboards: Expert-Driven Private Evaluations',
  href: '#',
};

const researchItems = [
  { label: 'Research', title: 'FORTRESS: Risk Assessment for National Security', href: '#' },
  { label: 'Research', title: 'Adaptive Guidance for Reasoning Models', href: '#' },
  { label: 'Research', title: 'Agent RLVR', href: '#' },
  { label: 'Research', title: 'Red Teaming Roadmap', href: '#' },
];

export function FrontierResearch() {
  const { ref, isInView } = useInView();

  return (
    <section ref={ref as React.RefObject<HTMLElement>} className="bg-[var(--pyri-bg-light)] text-[var(--pyri-text-primary)] py-20 md:py-28">
      <div className="max-w-7xl mx-auto px-6">
        <h2
          className={`text-3xl md:text-4xl font-semibold text-[var(--pyri-text-primary)] mb-4 transition-all duration-700 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          Frontier AI Research
        </h2>
        <p
          className={`text-lg text-[var(--pyri-text-secondary)] max-w-3xl mb-12 transition-all duration-700 delay-75 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          SEAL (Safety, Evaluations, and Alignment Lab) is our research initiative to improve model capabilities through challenging private evaluations and novel research.
        </p>
        <div className="space-y-4">
          <a
            href={leaderboardItem.href}
            className={`flex flex-col sm:flex-row sm:items-center gap-2 p-4 rounded-lg border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-white)] no-underline text-[var(--pyri-text-primary)]
              transition-all duration-300 hover:bg-[var(--pyri-bg-hover)] hover:border-[var(--pyri-primary)]/30
              ${isInView ? 'opacity-100 translate-x-0' : 'opacity-0 -translate-x-4'}`}
            style={{ transitionDelay: isInView ? '150ms' : '0ms' }}
          >
            <span className="text-xs uppercase tracking-wider text-[var(--pyri-text-gray)] w-24 shrink-0">
              {leaderboardItem.label}
            </span>
            <span className="font-medium">{leaderboardItem.title}</span>
          </a>
          {researchItems.map((item, i) => (
            <a
              key={item.title}
              href={item.href}
              className={`flex flex-col sm:flex-row sm:items-center gap-2 p-4 rounded-lg border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-white)] no-underline text-[var(--pyri-text-primary)]
                transition-all duration-300 hover:bg-[var(--pyri-bg-hover)] hover:border-[var(--pyri-primary)]/30
                ${isInView ? 'opacity-100 translate-x-0' : 'opacity-0 -translate-x-4'}`}
              style={{ transitionDelay: isInView ? `${200 + i * 50}ms` : '0ms' }}
            >
              <span className="text-xs uppercase tracking-wider text-[var(--pyri-text-gray)] w-24 shrink-0">
                {item.label}
              </span>
              <span className="font-medium">{item.title}</span>
            </a>
          ))}
        </div>
        <div className="mt-12 flex flex-wrap gap-4">
          <a
            href="#"
            className="inline-flex items-center gap-1 px-5 py-3 rounded border border-[var(--pyri-primary)] bg-[var(--pyri-primary)] text-white font-medium text-sm no-underline transition-all duration-200 hover:bg-[var(--pyri-primary-hover)]"
          >
            Book a Demo <span aria-hidden>→</span>
          </a>
          <a
            href="#"
            className="inline-flex items-center gap-1 text-[var(--pyri-primary)] font-medium text-sm hover:underline no-underline"
          >
            Build AI <span aria-hidden>→</span>
          </a>
        </div>
      </div>
    </section>
  );
}
