import { useInView } from '../hooks/useInView';

const problems = [
  {
    title: '"Dozens books read. Zero ability to articulate growth."',
    body: 'Someone asks how reading changed your thinking this year. You freeze. 300+ hours invested, but all you manage is something vague about "broadening perspectives."',
    icon: '📚',
  },
  {
    title: '"Third time reading this passage. Still lost."',
    body: 'Rereading Kahneman again. Writing "think more about this..." in the margin. You\'ll see this same note next year, still unresolved.',
    icon: '🔖',
  },
  {
    title: '"Perfect quote for Sarah. Already forgotten by dinner."',
    body: "That Alain de Botton passage about marriage — she'd love it. By evening, you can't remember which book, which page, which insight.",
    icon: '💬',
  },
  {
    title: '"2am epiphany. No one to share it with."',
    body: "Marcus Aurelius on mortality hits deep. Your spouse sleeps. Your friends won't understand. You're alone with profound thoughts and Reddit strangers.",
    icon: '🌙',
  },
];

export function PyriProblemsSection() {
  const { ref, isInView } = useInView();

  return (
    <section
      ref={ref as React.RefObject<HTMLElement>}
      id="moments-every-reader-dreads"
      className="bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] py-20 md:py-28 border-t border-[var(--pyri-gray-light)]"
    >
      <div className="max-w-7xl mx-auto px-6">
        <h2
          className={`text-center text-3xl md:text-4xl font-bold text-[var(--pyri-text-primary)] mb-12 transition-all duration-700 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          Moments Every Reader Dreads
        </h2>
        <div className="grid md:grid-cols-2 gap-6">
          {problems.map((item, i) => (
            <div
              key={item.title}
              className={`rounded-xl border border-[var(--pyri-gray-light)] border-l-4 border-l-[var(--pyri-primary)] bg-[var(--pyri-bg-light)] p-6 transition-all duration-500 hover:shadow-[var(--pyri-shadow-card)] hover:border-[var(--pyri-primary)]/30 ${
                isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
              }`}
              style={{ transitionDelay: isInView ? `${100 + i * 80}ms` : '0ms' }}
            >
              <div className="flex items-start gap-3 mb-3">
                <span className="text-2xl" aria-hidden>{item.icon}</span>
                <h3 className="text-lg font-semibold text-[var(--pyri-primary)] mt-0">
                  {item.title}
                </h3>
              </div>
              <p className="text-[var(--pyri-text-secondary)] leading-relaxed mb-0">
                {item.body}
              </p>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}
