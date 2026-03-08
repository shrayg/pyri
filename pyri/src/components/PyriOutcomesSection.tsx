import { useInView } from '../hooks/useInView';

const outcomes = [
  {
    title: 'Living Knowledge',
    body: 'Your insights evolve from scattered notes into a living, breathing knowledge graph that grows with every book.',
    bullets: [
      'See patterns across years of reading',
      'Discover unexpected connections',
      'Build on past insights naturally',
    ],
    icon: '🧠',
  },
  {
    title: 'Deeper Understanding',
    body: 'Master analytical reading within books and synoptic reading across them—transforming how you think and act.',
    bullets: [
      'Internalize complex ideas effortlessly',
      'Apply insights to real challenges',
      'Develop original perspectives',
    ],
    icon: '✨',
  },
  {
    title: 'Write in Flow',
    body: 'Create in perfect sync with your past self. Pyri recalls not just what you read, but how it moved you.',
    bullets: [
      'Write with emotional resonance',
      'Access the perfect quote instantly',
      'Channel past inspiration on demand',
    ],
    icon: '✍️',
  },
];

export function PyriOutcomesSection() {
  const { ref, isInView } = useInView();

  return (
    <section
      ref={ref as React.RefObject<HTMLElement>}
      id="outcomes"
      className="bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] py-20 md:py-28 border-t border-[var(--pyri-gray-light)]"
    >
      <div className="max-w-7xl mx-auto px-6">
        <div className="text-center mb-12">
          <p
            className={`text-xs uppercase tracking-wider font-semibold text-[var(--pyri-primary)] mb-3 transition-all duration-700 ${
              isInView ? 'opacity-100' : 'opacity-0'
            }`}
          >
            Your Intellectual Transformation
          </p>
          <h2
            className={`text-3xl md:text-4xl font-bold text-[var(--pyri-text-primary)] mb-4 transition-all duration-700 delay-75 ${
              isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
            }`}
          >
            From Reader to Thinker
          </h2>
          <p
            className={`text-lg text-[var(--pyri-text-secondary)] max-w-xl mx-auto transition-all duration-700 delay-100 ${
              isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
            }`}
          >
            With Pyri, you read voraciously, think profoundly, and write in flow.
          </p>
        </div>

        <div className="grid md:grid-cols-3 gap-6">
          {outcomes.map((card, i) => (
            <div
              key={card.title}
              className={`rounded-xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-light)] p-6 md:p-8 transition-all duration-500 hover:shadow-[var(--pyri-shadow-card)] hover:border-[var(--pyri-primary)]/20 ${
                isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
              }`}
              style={{ transitionDelay: isInView ? `${150 + i * 100}ms` : '0ms' }}
            >
              <span className="text-3xl mb-4 block" aria-hidden>{card.icon}</span>
              <h3 className="text-xl font-bold text-[var(--pyri-text-primary)] mb-3">
                {card.title}
              </h3>
              <p className="text-[var(--pyri-text-secondary)] leading-relaxed mb-4">
                {card.body}
              </p>
              <ul className="list-none p-0 m-0 space-y-2">
                {card.bullets.map((bullet) => (
                  <li key={bullet} className="flex items-start gap-2 text-[var(--pyri-text-primary)]">
                    <span className="text-[var(--pyri-primary)] shrink-0">→</span>
                    <span>{bullet}</span>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}
