import { useInView } from '../hooks/useInView';

const steps = [
  {
    number: 1,
    title: 'Read',
    lead: 'Highlight as usual.',
    body: 'Pyri watches you read, automatically capturing context: your reading speed, what you skip, and your emotional state when you highlight.',
    imageAlt: 'Reading interface',
  },
  {
    number: 2,
    title: 'Remember',
    lead: 'Pyri connects the dots.',
    body: 'Your highlights become nodes in your personal knowledge graph. Pyri links new insights to previous readings. Connect ideas across different sources.',
    imageAlt: 'Reflection tools',
    reverse: true,
  },
  {
    number: 3,
    title: 'Write',
    lead: 'Pyri assembles your insights.',
    body: 'Writing a report? Pyri surfaces relevant quotes, connects related concepts, and helps you build arguments.',
    imageAlt: 'Writing interface',
  },
];

export function HowPyriWorksSection() {
  const { ref, isInView } = useInView();

  return (
    <section
      ref={ref as React.RefObject<HTMLElement>}
      id="how-it-works"
      className="bg-[var(--pyri-bg-light)] text-[var(--pyri-text-primary)] py-20 md:py-28 border-t border-[var(--pyri-gray-light)]"
    >
      <div className="max-w-7xl mx-auto px-6">
        <div className="text-center mb-16">
          <h2
            className={`text-3xl md:text-4xl font-bold text-[var(--pyri-text-primary)] mb-4 transition-all duration-700 ${
              isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
            }`}
          >
            How Pyri Works
          </h2>
          <p
            className={`text-lg text-[var(--pyri-text-secondary)] max-w-xl mx-auto transition-all duration-700 delay-75 ${
              isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
            }`}
          >
            Three simple steps that transform how you absorb and apply knowledge
          </p>
        </div>

        <div className="space-y-20 md:space-y-24">
          {steps.map((step, i) => (
            <div
              key={step.number}
              className={`grid md:grid-cols-2 gap-8 md:gap-12 items-center ${
                step.reverse ? 'md:grid-flow-dense' : ''
              }`}
            >
              <div
                className={`rounded-xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-white)] p-6 md:p-8 shadow-[var(--pyri-shadow-card)] transition-all duration-500 ${
                  step.reverse ? 'md:col-start-2' : ''
                } ${isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'}`}
                style={{ transitionDelay: isInView ? `${150 + i * 120}ms` : '0ms' }}
              >
                <div className="flex items-center gap-3 mb-4">
                  <span className="flex items-center justify-center w-10 h-10 rounded-full bg-[var(--pyri-primary)] text-white font-bold text-lg">
                    {step.number}
                  </span>
                  <h3 className="text-xl md:text-2xl font-bold text-[var(--pyri-text-primary)] m-0">
                    {step.title}
                  </h3>
                </div>
                <p className="text-[var(--pyri-text-secondary)] leading-relaxed mb-0">
                  <strong className="text-[var(--pyri-text-primary)]">{step.lead}</strong>{' '}
                  {step.body}
                </p>
              </div>
              <div
                className={`flex items-center justify-center min-h-[200px] rounded-xl bg-[var(--pyri-blue-light)]/40 border border-[var(--pyri-gray-light)] ${step.reverse ? 'md:col-start-1 md:row-start-1' : ''}`}
                style={{ transitionDelay: isInView ? `${200 + i * 120}ms` : '0ms' }}
              >
                <span className="text-[var(--pyri-text-gray)] text-sm" aria-hidden>
                  [ {step.imageAlt} ]
                </span>
              </div>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}
