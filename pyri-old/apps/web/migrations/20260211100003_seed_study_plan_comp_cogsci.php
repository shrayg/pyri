<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class SeedStudyPlanCompCogsci extends AbstractMigration
{
    /**
     * Seed initial computational cognitive science study plan for Haihao.
     * Structure from Monday plan Section 8.3.
     */
    public function up(): void
    {
        // Use variables to track phase IDs
        $this->execute("SET @phase1_id := 0");
        $this->execute("SET @phase2_id := 0");
        $this->execute("SET @phase3_id := 0");

        // =====================================================================
        // Phase 1: Foundations (Weeks 1-3)
        // =====================================================================
        $this->execute("
            INSERT IGNORE INTO study_plan_items
            (user_id, plan_id, content_type, title, description, sort_order, priority, status)
            VALUES
            (1, 'comp-cogsci-2026', 'concept',
             'Phase 1: Foundations (Weeks 1-3)',
             'Core readings in computational cognitive science and reading science',
             0, 'critical', 'not_started')
        ");
        $this->execute("SET @phase1_id = LAST_INSERT_ID()");

        // Phase 1 items
        $this->execute("
            INSERT IGNORE INTO study_plan_items
            (user_id, plan_id, content_type, parent_id, title, description, sort_order, priority, status, estimated_time_minutes)
            VALUES
            (1, 'comp-cogsci-2026', 'book_chapter', @phase1_id,
             '\"Laws of Thought\" — Introduction',
             'Orientation: what is this field, why math for thought. Tom Griffiths (2026).',
             1, 'critical', 'not_started', 45),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase1_id,
             '\"Laws of Thought\" — Ch 8: Brain Models and Mind Models',
             'The bridge between J-L and computational approaches.',
             2, 'critical', 'not_started', 90),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase1_id,
             '\"Laws of Thought\" — Ch 12: Probability Is the New Logic',
             'Core argument: why Bayesian > logical frameworks.',
             3, 'critical', 'not_started', 90),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase1_id,
             '\"Laws of Thought\" — Ch 13: Universal Laws of Cognition',
             'The payoff: what the laws actually are.',
             4, 'critical', 'not_started', 90),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase1_id,
             'David Marr — \"Vision\" Ch 1',
             'Computational / algorithmic / implementation distinction. Marr (1982).',
             5, 'critical', 'not_started', 30),

            (1, 'comp-cogsci-2026', 'paper', @phase1_id,
             'J-L \"Mental Models and Probabilistic Thinking\" (1994)',
             'J-L\'s response to the Bayesian challenge.',
             6, 'high', 'not_started', 60),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase1_id,
             'Return to J-L \"Mental Models\" Ch 15 with new context',
             'Re-read with landscape knowledge. Johnson-Laird (1983).',
             7, 'high', 'not_started', 60),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase1_id,
             'Kintsch \"Comprehension\" — Ch 1-3',
             'Construction-Integration model in full. Kintsch (1998).',
             8, 'high', 'not_started', 120)
        ");

        // =====================================================================
        // Phase 2: Mathematical Tools (Weeks 3-5)
        // =====================================================================
        $this->execute("
            INSERT IGNORE INTO study_plan_items
            (user_id, plan_id, content_type, title, description, sort_order, priority, status)
            VALUES
            (1, 'comp-cogsci-2026', 'concept',
             'Phase 2: Mathematical Tools (Weeks 3-5)',
             'Graphical models, Bayesian inference, and formal frameworks',
             100, 'critical', 'not_started')
        ");
        $this->execute("SET @phase2_id = LAST_INSERT_ID()");

        // Phase 2 items
        $this->execute("
            INSERT IGNORE INTO study_plan_items
            (user_id, plan_id, content_type, parent_id, title, description, sort_order, priority, status, estimated_time_minutes)
            VALUES
            (1, 'comp-cogsci-2026', 'book_chapter', @phase2_id,
             '\"Bayesian Models of Cognition\" — Ch 4: Graphical Models',
             'Your lattice IS a graphical model.',
             101, 'critical', 'not_started', 120),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase2_id,
             '\"Bayesian Models of Cognition\" — Ch 3: Bayesian Inference',
             'Priors, likelihoods, posteriors — Pyri\'s update mechanism.',
             102, 'critical', 'not_started', 90),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase2_id,
             '\"Bayesian Models of Cognition\" — Ch 9: Growth of Knowledge',
             'How knowledge structures grow.',
             103, 'high', 'not_started', 90),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase2_id,
             '\"Bayesian Models of Cognition\" — Ch 13: Resource-Rational Analysis',
             'Cognitive load formalized.',
             104, 'critical', 'not_started', 90),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase2_id,
             '\"Laws of Thought\" — Ch 6: Categories, Spaces, Features',
             'How to represent concepts mathematically.',
             105, 'high', 'not_started', 90),

            (1, 'comp-cogsci-2026', 'paper', @phase2_id,
             'Spectral graph theory review (Chung, 1997 — Ch 1-2)',
             'Algebraic connectivity, Fiedler vector.',
             106, 'medium', 'not_started', 120)
        ");

        // =====================================================================
        // Phase 3: Integration + Advanced (Weeks 5-8)
        // =====================================================================
        $this->execute("
            INSERT IGNORE INTO study_plan_items
            (user_id, plan_id, content_type, title, description, sort_order, priority, status)
            VALUES
            (1, 'comp-cogsci-2026', 'concept',
             'Phase 3: Integration + Advanced (Weeks 5-8)',
             'Synthesis, conceptual development, and theory of mind',
             200, 'critical', 'not_started')
        ");
        $this->execute("SET @phase3_id = LAST_INSERT_ID()");

        // Phase 3 items
        $this->execute("
            INSERT IGNORE INTO study_plan_items
            (user_id, plan_id, content_type, parent_id, title, description, sort_order, priority, status, estimated_time_minutes)
            VALUES
            (1, 'comp-cogsci-2026', 'book_chapter', @phase3_id,
             '\"Bayesian Models of Cognition\" — Ch 22: A Bayesian Conversation',
             'Conversation as inference.',
             201, 'high', 'not_started', 60),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase3_id,
             '\"Bayesian Models of Cognition\" — Ch 20: Cognitive Development',
             'How understanding develops.',
             202, 'high', 'not_started', 90),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase3_id,
             'Susan Carey — \"The Origin of Concepts\" (Ch 1-3)',
             'Conceptual change. Carey (2009).',
             203, 'medium', 'not_started', 180),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase3_id,
             'Wolf — \"Reader, Come Home\" (re-read with new framework)',
             'Deep reading mapped to computational framework. Wolf (2018).',
             204, 'medium', 'not_started', 120),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase3_id,
             'Oaksford & Chater — \"Bayesian Rationality\" (Ch 1-3)',
             'The Bayesian challenge to mental models. O&C (2007).',
             205, 'medium', 'not_started', 120),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase3_id,
             '\"Laws of Thought\" — Ch 15: Putting It All Together',
             'Griffiths\' synthesis.',
             206, 'medium', 'not_started', 90),

            (1, 'comp-cogsci-2026', 'book_chapter', @phase3_id,
             '\"Bayesian Models of Cognition\" — Ch 14: Theory of Mind',
             'Inverse planning — Pyri modeling reader\'s goals.',
             207, 'medium', 'not_started', 90)
        ");
    }

    /**
     * Rollback: remove all seeded items for this plan.
     */
    public function down(): void
    {
        $this->execute("
            DELETE FROM study_plan_items
            WHERE plan_id = 'comp-cogsci-2026'
            AND user_id = 1
        ");
    }
}
