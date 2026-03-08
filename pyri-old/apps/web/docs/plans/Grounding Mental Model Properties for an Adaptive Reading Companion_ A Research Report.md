# Grounding Mental Model Properties for an Adaptive Reading Companion: A Research Report

**Author:** Manus AI
**Date:** February 03, 2026

## 1. Executive Summary

This report presents a comprehensive review of the literature on knowledge representation and learner modeling to inform the design of Pyri, an AI reading companion. The current five-property model (Sensitivity, Bandwidth, Automaticity, Precision, Latency) is a reasonable first pass but can be significantly improved by grounding it in established cognitive science and educational measurement theories. Our research indicates that the current properties are partially redundant and incomplete, missing key dimensions of understanding, particularly the distinction between different types of knowledge (e.g., factual, conceptual, procedural) and the presence of specific misconceptions.

We recommend a revised, two-dimensional property set that aligns with the revised Bloom's Taxonomy, capturing both the **Cognitive Process** and **Knowledge Type**. This new model would replace the current properties with a more robust and theoretically justified framework. We also provide concrete Bayesian update formulas based on Bayesian Knowledge Tracing (BKT), suggest a multi-faceted validation strategy, and identify key open questions for empirical investigation. The proposed changes will enable Pyri to build a more accurate and actionable model of a user's understanding, leading to more effective and personalized learning support.

## 2. Introduction

Pyri aims to be an AI reading companion that tracks user understanding, not just reading progress. It does this by building a personal knowledge graph where each concept node has properties describing the user's mental model. The current properties are based on a preliminary interpretation of Johnson-Laird's "Mental Models" framework [1]. This research was commissioned to re-evaluate these properties from the ground up, drawing on decades of research in educational psychology, psychometrics, and intelligent tutoring systems. The goal is to provide a theoretically sound and practically applicable foundation for Pyri's knowledge representation layer.

This report surveys major learner modeling frameworks, explores the multifaceted nature of "understanding," analyzes existing adaptive learning systems, and provides concrete recommendations for a new property set, its implementation, and its validation.

## 3. Literature Survey of Learner Modeling Frameworks

A variety of computational models have been developed to track learner knowledge. The most prominent are summarized below.

| Framework | Core Idea | Key Parameters/Representation | Reference |
| :--- | :--- | :--- | :--- |
| **Bayesian Knowledge Tracing (BKT)** | Models knowledge as a latent binary variable (known/unknown) and updates probability based on performance. | `p(L0)` (prior knowledge), `p(T)` (learn), `p(G)` (guess), `p(S)` (slip) | [2] |
| **Deep Knowledge Tracing (DKT)** | Uses Recurrent Neural Networks (RNNs) to model knowledge as a continuous vector in a high-dimensional space. | A hidden state vector that changes over time. | [3] |
| **Item Response Theory (IRT)** | Models the probability of a correct response based on the test-taker's ability and the item's characteristics. | Person: `θ` (ability). Item: `b` (difficulty), `a` (discrimination), `c` (guessing). | [4] |
| **ACT-R Theory** | A cognitive architecture that models knowledge as declarative chunks and procedural rules. | Declarative memory: activation, base-level strength. Procedural memory: production rules. | [5] |
| **Knowledge Space Theory (KST)** | Represents knowledge as a set of discrete states, where each state is a collection of problems a student can solve. | A knowledge structure (a collection of feasible knowledge states) based on prerequisite relationships. | [6] |

These frameworks offer different trade-offs. BKT is simple, interpretable, and widely used. DKT is more powerful but less interpretable. IRT is a standard in psychometrics but focuses on static ability assessment. ACT-R is a comprehensive cognitive theory but is complex to implement. KST is powerful for well-defined domains with clear prerequisite structures.

## 4. Dimensions of "Understanding"

The term "understanding" is complex and multidimensional. Research in educational psychology provides several frameworks for decomposing it.

### 4.1. Revised Bloom's Taxonomy

Anderson and Krathwohl's revision of Bloom's Taxonomy presents a two-dimensional framework [7].

*   **The Knowledge Dimension:** What is being learned.
    *   **Factual:** Basic facts, terminology (e.g., knowing the definition of "photosynthesis").
    *   **Conceptual:** Principles, theories, models (e.g., understanding the process of photosynthesis).
    *   **Procedural:** How to do something, methods, skills (e.g., how to design an experiment to test photosynthesis).
    *   **Metacognitive:** Knowledge of one's own cognition, learning strategies (e.g., knowing that one is confused about photosynthesis and needs to re-read a section).

*   **The Cognitive Process Dimension:** How it is being learned.
    *   Remembering, Understanding, Applying, Analyzing, Evaluating, Creating.

This framework suggests that a learner can have different levels of mastery across different types of knowledge for the same concept.

### 4.2. SOLO Taxonomy

The Structure of Observed Learning Outcomes (SOLO) taxonomy, developed by Biggs and Collis, describes levels of increasing complexity in a student's understanding [8].

1.  **Prestructural:** The student misses the point.
2.  **Unistructural:** The student focuses on one relevant aspect.
3.  **Multistructural:** The student focuses on several relevant aspects, but they are treated independently.
4.  **Relational:** The different aspects are integrated into a coherent whole.
5.  **Extended Abstract:** The integrated whole is generalized to a new topic or area.

SOLO provides a powerful lens for evaluating the *structure* and *integration* of a learner's knowledge, which aligns well with Pyri's graph-based representation.

### 4.3. Concept Inventories

Concept inventories, like the Force Concept Inventory (FCI) in physics, are assessments designed to identify specific misconceptions [9]. They reveal that students often hold persistent, incorrect mental models that are resistant to instruction. This highlights the importance of not just measuring the *amount* of knowledge, but also its *correctness* and the presence of specific, predictable errors.

## 5. Analysis of Existing Learner Modeling Systems

*   **ALEKS:** Based on Knowledge Space Theory, ALEKS uses adaptive assessment to efficiently determine a student's knowledge state—the specific set of topics they have mastered within a domain's prerequisite structure [6]. It models knowledge as binary (mastered/not mastered).
*   **Carnegie Learning's Cognitive Tutors:** Based on ACT-R, these tutors model student knowledge at a fine-grained level of individual production rules (skills). They use BKT to track the probability that a student has mastered each rule [5].
*   **Knewton:** This system uses a proprietary machine learning approach. It builds a complex graph of concepts and uses student interaction data to infer proficiency on each concept and recommend a personalized learning path [10].

These systems show a split between discrete (ALEKS, Cognitive Tutors) and continuous (Knewton) knowledge representations. The most successful and well-understood systems (ALEKS, Cognitive Tutors) rely on highly structured domain models.

## 6. Critique of Pyri's Current Properties

We can now evaluate Pyri's current five properties in light of the research.

| Property | Research-Based Critique | Recommendation |
| :--- | :--- | :--- |
| **Sensitivity** | Vague. Could map to BKT's `p(L0)` (prior) or IRT's `θ` (ability). Overlaps with Precision. | **Drop.** Replace with more specific properties. |
| **Bandwidth** | Good concept. Aligns with the Relational and Extended Abstract levels of the SOLO taxonomy. | **Keep, but refine.** Rename to **Connectedness** or **Integration**. |
| **Automaticity** | Important concept, related to ACT-R's proceduralization and retrieval speed. Overlaps significantly with Latency. | **Merge** with Latency into a single **Fluency** property. |
| **Precision** | Crucial. Aligns with the need to detect misconceptions (from concept inventories) and distinguish between knowledge types (from Bloom's). | **Keep and expand.** This is a key property but needs more structure. |
| **Latency** | A direct measure of retrieval speed, a core component of ACT-R's model of memory. | **Merge** with Automaticity into a single **Fluency** property. |

**Overall Assessment:** The current properties are a good starting point but are not orthogonal and miss key dimensions. They mix cognitive states (Precision) with performance characteristics (Latency, Automaticity) and structural properties (Bandwidth). A more principled approach is needed.

## 7. Proposed Property Set for Pyri

We propose a new, two-dimensional property set inspired by the revised Bloom's Taxonomy. For each concept in the user's Lattice, Pyri would track a vector of properties, where each property represents a different type of knowledge.

**Proposed Core Property: `Mastery`**

Instead of multiple overlapping properties, we propose a single core `Mastery` property, which is itself a vector with four components corresponding to the Knowledge Dimension of Bloom's Taxonomy:

1.  **`Mastery.Factual` (0-1):** The probability that the user can recall or recognize basic facts and terminology related to the concept.
2.  **`Mastery.Conceptual` (0-1):** The probability that the user understands the principles, models, and relationships that make up the concept.
3.  **`Mastery.Procedural` (0-1):** The probability that the user can apply the concept to perform a task or solve a problem.
4.  **`Mastery.Metacognitive` (0-1):** The probability that the user is aware of their own understanding of the concept and can apply learning strategies effectively.

Each of these `Mastery` sub-properties would be updated independently using Bayesian inference. This model is more expressive than the current one. For example, a user might have high `Mastery.Factual` for a concept (they've memorized the definition) but low `Mastery.Conceptual` (they don't really understand it).

**Additional Proposed Properties:**

*   **`Misconception` (Categorical):** Stores the identifier of a specific, known misconception the user is believed to hold (e.g., `force_implies_motion`). This is informed by research on concept inventories. Initially null, it gets populated when Pyri detects evidence of a specific error.
*   **`Fluency` (Continuous, >0):** A measure of the speed and effortlessness of retrieval and application. This combines the old `Automaticity` and `Latency` properties and can be modeled as the inverse of the average time taken for correct responses related to the concept.
*   **`Connectedness` (Integer, >=0):** The number of strong links between this concept and other concepts in the user's Lattice. This directly replaces `Bandwidth` and reflects the SOLO taxonomy's emphasis on relational understanding.

## 8. Bayesian Update Mechanics

The `Mastery` vector can be updated using the principles of Bayesian Knowledge Tracing (BKT) [2]. For each sub-property (e.g., `Mastery.Conceptual`), we would maintain four parameters:

*   `p(L0)`: The prior probability of mastery.
*   `p(T)`: The probability of learning from an interaction.
*   `p(G)`: The probability of guessing correctly without mastery.
*   `p(S)`: The probability of slipping (making a mistake) despite mastery.

The core update formulas are as follows:

1.  **Posterior after correct observation:**
    `p(L|correct) = (p(L) * (1 - p(S))) / (p(L) * (1 - p(S)) + (1 - p(L)) * p(G))`

2.  **Posterior after incorrect observation:**
    `p(L|incorrect) = (p(L) * p(S)) / (p(L) * p(S) + (1 - p(L)) * (1 - p(G)))`

3.  **Applying the learning rate:**
    `p(L_new) = p(L|obs) + (1 - p(L|obs)) * p(T)`

These updates would be applied after each user interaction (highlight, question, note). The key challenge is to map these noisy behavioral signals to `correct` or `incorrect` observations for each of the four `Mastery` types. For example, a user asking "what does this word mean?" could be an `incorrect` observation for `Mastery.Factual`, while a highlight on a key sentence might be a weak `correct` observation for `Mastery.Conceptual`.

For implementation, we recommend using the **pyBKT** library, which is a robust and well-documented open-source implementation of BKT and its variants [11].

## 9. Validation Strategy

Validating a learner model is notoriously difficult because knowledge is a latent construct. A multi-pronged approach is required:

1.  **Predictive Validity:** The model's primary function is to predict future performance. We should measure how well the `Mastery` properties predict user performance on quizzes, in-text questions, and other assessments. Standard metrics like AUC and RMSE can be used.
2.  **Convergent Validity:** Correlate the model's `Mastery` estimates with external measures of understanding, such as scores on validated concept inventories or expert teacher ratings.
3.  **Construct Validity:** Design experiments to test the model's theoretical assumptions. For example, does an intervention designed to improve conceptual understanding primarily affect the `Mastery.Conceptual` property? Do tasks requiring application primarily engage the `Mastery.Procedural` property?
4.  **Qualitative Validation:** Conduct think-aloud studies where users read with Pyri. Compare their verbalized thoughts and self-assessments with Pyri's internal model of their understanding. This can provide rich insights into where the model succeeds and fails.

## 10. Open Research Questions

1.  **Mapping Behaviors to Evidence:** What is the correct mapping from noisy user behaviors (highlights, chat questions, reading time) to evidence of `Mastery` for each of the four knowledge types? This is the most critical empirical question and will likely require significant data analysis and experimentation.
2.  **Domain-Adaptivity:** Should the BKT parameters (`p(T)`, `p(G)`, `p(S)`) be universal, or should they adapt based on the domain (e.g., learning math vs. history)? The literature suggests that while the properties themselves can be universal, the parameters may need to be domain-specific.
3.  **Forgetting:** How should the model account for knowledge decay over time? Standard BKT does not include a forgetting parameter, but extensions exist. Is forgetting a significant factor in the context of reading a single book?

## 11. Open-Source Implementations

*   **pyBKT:** A Python library for Bayesian Knowledge Tracing. Highly recommended for implementing the `Mastery` property updates. [11]
*   **pyKT:** A Python library for benchmarking deep learning-based knowledge tracing models. Useful for comparing the proposed BKT-based model with more complex DKT approaches. [12]
*   **EdNet:** A massive (131M interactions) open dataset for knowledge tracing research. While not directly applicable to Pyri's reading context, it is an invaluable resource for developing and testing KT models. [13]

## 12. Conclusion

The current mental model properties in Pyri are a functional starting point, but they lack the theoretical grounding and specificity needed for a truly adaptive reading companion. By adopting a new property set based on the revised Bloom's Taxonomy and implementing it with established Bayesian Knowledge Tracing methods, Pyri can develop a more accurate, interpretable, and actionable model of user understanding. This will enable more effective personalization and ultimately, a more powerful learning experience for the user.

## 13. References

[1] Johnson-Laird, P. N. (1983). *Mental models: Towards a cognitive science of language, inference, and consciousness*. Harvard University Press.
[2] Corbett, A. T., & Anderson, J. R. (1994). Knowledge tracing: A model of skill acquisition. In *User modeling and user-adapted interaction*, 3(4), 253-278.
[3] Piech, C., Bassen, J., Stamper, J., Sutskever, I., & Ng, A. (2015). Deep knowledge tracing. In *Advances in neural information processing systems*, 28.
[4] Hambleton, R. K., Swaminathan, H., & Rogers, H. J. (1991). *Fundamentals of item response theory*. Sage.
[5] Anderson, J. R. (2007). *How can the human mind occur in the physical universe?*. Oxford University Press.
[6] Doignon, J. P., & Falmagne, J. C. (2012). *Knowledge spaces*. Springer Science & Business Media.
[7] Anderson, L. W., Krathwohl, D. R., Airasian, P. W., Cruikshank, K. A., Mayer, R. E., Pintrich, P. R., ... & Wittrock, M. C. (2001). *A taxonomy for learning, teaching, and assessing: A revision of Bloom's Taxonomy of educational objectives*. Longman.
[8] Biggs, J. B., & Collis, K. F. (2014). *Evaluating the quality of learning: The SOLO taxonomy (Structure of the Observed Learning Outcome)*. Academic Press.
[9] Hestenes, D., Wells, M., & Swackhamer, G. (1992). Force concept inventory. *The physics teacher*, 30(3), 141-158.
[10] Osadcha, K., Osadchyi, V., Semerikov, S., & Spirin, O. (2020). The review of the adaptive learning systems for the formation of individual educational trajectory. In *CEUR Workshop Proceedings*.
[11] Badrinath, A., et al. (2021). pyBKT: An Accessible Python Library of Bayesian Knowledge Tracing Models. *Proceedings of the 14th International Conference on Educational Data Mining*.
[12] pyKT-team. (2021). pyKT: A Python Library to Benchmark Deep Learning based Knowledge Tracing Models. *GitHub*. https://github.com/pykt-team/pykt-toolkit
[13] Choi, Y., et al. (2020). EdNet: A Large-Scale Hierarchical Dataset in Education. *Proceedings of the 13th International Conference on Educational Data Mining*.
