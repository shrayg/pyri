# Graph-Theoretic Foundations for Mental-Model Lattices in Pyri

## Problem framing and modeling commitments

Your v2 prompt reframes the “knowledge lattice” not just as an assessment substrate, but as a **theory-laden object** whose node-level attributes and topology should both (i) *mean something cognitively* and (ii) *support product mechanisms* like probing, propagation, and edge suggestions. fileciteturn0file0

A useful way to keep the math honest is to separate three layers that often get conflated:

**Representational layer (what the lattice “is”)**: a directed, typed graph \(G=(V,E)\) whose nodes \(v\in V\) denote mental models (concepts the reader can deploy), and whose edges \(e=(u\to v)\) denote relations like supports/depends-on/refines/extends. fileciteturn0file0

**Epistemic layer (what Pyri “believes”)**: for each node \(v\), Pyri maintains a belief distribution over a latent mastery state \(m_v\) (or a 5D latent state), updated from sparse probes (questions, cloze tasks, paraphrase checks, timed retrieval, etc.). This aligns naturally with variational/Bayesian formulations where beliefs are distributions rather than point estimates. citeturn21view0turn21view2

**Dynamical layer (how beliefs “move” over the graph)**: you pick an update law—e.g., diffusion-like smoothing on the graph, message passing on a factor graph, or active-inference-style updates driven by prediction errors—and then ask what topology implies about convergence, bottlenecks, and anomalies. citeturn19view0turn21view2turn15search17

This separation matters because your questions (“do the five node properties emerge from first principles?”, “is \(\lambda_2\) a learning-quality metric?”, “what’s an ‘optimal edge’?”) all depend on which of these layers you treat as primary.

## Deriving node properties from first principles

### Active inference and the free-energy principle as a generative account

In the free-energy principle (FEP) line associated with entity["people","Karl Friston","neuroscientist"], an agent maintains a **generative model** of how hidden causes produce sensory data, and it reduces variational free energy as a tractable bound on surprise. A key practical point for Pyri: these frameworks explicitly distinguish (a) *belief updating* (perception/inference) from (b) *choosing actions that sample the world* (active inference), both framed as ways to reduce prediction error / free energy. citeturn21view0turn21view2

Friston’s 2010 review makes two decompositions that are directly relevant to your five properties:

* Free energy can be written in forms that highlight “surprise and divergence,” and it also decomposes into **accuracy vs. complexity**—with action able to improve (sample) accuracy by seeking inputs consistent with current beliefs. citeturn21view0turn21view2  
* The same review connects FEP to **efficient coding / infomax** ideas: optimizing mutual information under representational-efficiency constraints becomes a special case of free-energy optimization in certain limits. citeturn21view0

That gives you a principled bridge from Bayesian belief states to information flow constraints (your “Bandwidth”), rather than treating bandwidth as a metaphor.

### Information-theoretic constraints and energy as “hard budgets”

Your prompt explicitly asks for a first-principles argument grounded in energy/information constraints. One clean way to do this is:

1) Treat each node \(v\) as a **compressive model** that explains some portion of the reader’s observations (responses, reading behavior, recall outcomes).  
2) Impose a constraint that representation and inference are limited—biologically, metabolic limits motivate efficiency; computationally, your app imposes latency and interaction-budget limits. citeturn21view3turn21view0

As an empirical grounding for the “energy is a real constraint” premise, neuroenergetics work notes that the human brain operates under tight power budgets (order-of-10–20 W), with strong implications for circuit organization and efficiency. citeturn21view3  
You’re not claiming Pyri is a brain—but you *are* claiming that under resource constraints, representations face a **rate–distortion-like tradeoff**: you cannot maximize fidelity, speed, and coverage simultaneously.

### Where your five properties are mathematically “tight” vs. “analogical”

Below is a rigor-first way to interpret each property as something you can measure and update:

**Precision (tight mapping)**  
In Bayesian/FEP contexts, “precision” is canonically the **inverse variance** (or a weighting on prediction errors). Precision controls how strongly new evidence updates beliefs. This is native to predictive coding / variational updates. citeturn21view2turn21view0

**Sensitivity (tight if defined as Bayesian surprise / prediction-error responsiveness)**  
If you define Sensitivity as *expected belief change* when encountering evidence relevant to \(v\), then a standard information-theoretic quantity fits:  
\[
\text{Sensitivity}(v) \;\approx\; \mathbb{E}\big[\mathrm{KL}(q_{t+1}(m_v)\,\|\,q_t(m_v))\big]
\]
This is “Bayesian surprise” (belief update magnitude), not just raw error. It aligns with the FEP idea that action/perception reduce prediction error and “surprise.” citeturn21view0turn21view2

**Latency (tight if defined as inference/update time constants)**  
In Friston-style “generalized predictive coding,” belief updates can be written as differential equations where states move via gradient descent on free energy; “how long it takes” is a property of the dynamical system (step sizes, precisions, coupling strengths). citeturn21view2turn21view0  
In graph terms (next section), if your propagation is diffusion-like, latency often scales with inverse spectral gaps (e.g., \(\sim 1/\lambda_2\)) for the slowest modes. citeturn19view0turn12search13turn15search17

**Bandwidth (partly tight; depends on whether you mean “information throughput” or “fan-out capacity”)**  
If Bandwidth means “how much information about \(m_v\) can be transmitted/observed per interaction,” then mutual-information framing is defensible (and explicitly connected to efficient coding in Friston 2010). citeturn21view0  
If Bandwidth instead means “how many adjacent concepts can be coordinated at once,” that’s closer to a computational-capacity/working-memory notion and needs a different grounding (e.g., bounded inference). citeturn23view0turn24view2

**Automaticity (mostly analogical unless grounded in priors/policy compression)**  
FEP/active inference can represent “habitual” or “policy prior” effects, but *automaticity as commonly used in education* (fast, low-effort, high reliability) is not a primitive variable of the FEP equations; it emerges from stable, high-precision beliefs and strong priors that reduce deliberative search. citeturn21view2turn23view0  
A defensible operationalization in Pyri is: Automaticity is high when performance is stable, high-confidence, and low-latency across contexts—i.e., low posterior entropy + fast convergence. This is more “tight” if you make it explicitly a function of posterior dispersion and response-time distributions. citeturn21view2turn23view0turn21view3

### Johnson–Laird’s economy constraints as a complementary derivation

entity["people","Philip Johnson-Laird","cognitive psychologist"]’s mental-model theory emphasizes that people reason by constructing models of possibilities, but they face computational intractability and working-memory limits—so cognitive systems exploit shortcuts, represent what is true while often omitting what is false (“principle of truth”), and aim for conclusions that are parsimonious and informative rather than trivial restatements. citeturn23view0  
In his historical account, Johnson-Laird also explicitly discusses “abbreviated” models in discourse comprehension—models can be incomplete, with the mind filling in material to make narratives coherent. citeturn24view2turn24view0

That gives you a second, non-FEP derivation of a similar attribute set:

* **Bandwidth** ≈ how many alternative possibilities/models the reader can keep “live.”  
* **Latency** ≈ time to construct/inspect models and find counterexamples.  
* **Automaticity** ≈ when a single “preferred model” suffices quickly (low search).  
* **Precision** ≈ how constrained the model is (fewer degrees of freedom / less ambiguity).  
* **Sensitivity** ≈ how easily contradictions trigger model revision.

The key nuance: Johnson–Laird supports your five properties at the level of **computational constraints**, but not as unique or inevitable primitives; they are *one plausible coordinate system* over the latent state space of reasoning.

### Concrete example on a 24-node lattice

Suppose your 24 nodes include concepts like “coreference resolution,” “causal inference,” “character motivation,” “metaphor,” and “domain vocabulary,” linked by supports/depends-on edges.

One probe (e.g., a short question asking the reader to justify a character action using textual evidence) updates beliefs on multiple nodes. In a belief-based implementation:

* Sensitivity of “character motivation” could be the expected KL jump in its belief distribution after such probes. citeturn21view2turn21view0  
* Precision is the inverse posterior variance on that node. citeturn21view2  
* Latency can be tied to observed response-time distributions or to the number of exposures needed before the posterior stabilizes (a practical proxy for dynamical convergence). citeturn21view2turn21view3  
* Bandwidth can be approximated by the mutual information between probe outcomes and node state under your generative model (and is conceptually consistent with the FEP↔efficient coding link). citeturn21view0  
* Automaticity can be defined as low-latency + high-precision + consistency across contexts, matching the “abbreviated model” idea: little deliberation, strong priors, stable performance. citeturn23view0turn24view2

## Topology as a measure of “learning quality”

### Why algebraic connectivity is a legitimate candidate metric

For an undirected (or symmetrized) graph, the Laplacian \(L\) has eigenvalues
\[
0=\lambda_1 \le \lambda_2 \le \cdots \le \lambda_n.
\]
entity["people","Miroslav Fiedler","mathematician"] introduced \(\lambda_2\) as **algebraic connectivity**, with classic properties: \(\lambda_2>0\) iff the graph is connected, and \(\lambda_2\) is nondecreasing as edges are added (for graphs on the same vertex set). citeturn12search37turn10view0turn15search17

This becomes meaningful for Pyri if (and only if) your belief propagation resembles a **diffusion/consensus-like** dynamic on a graph (even approximately). In that regime:

* \(\lambda_2\) (or spectral gaps more generally) controls the slowest modes of convergence—i.e., the bottlenecks through which updates must pass. citeturn19view0turn15search17  
* entity["people","Arpita Ghosh","computer scientist"] and entity["people","Stephen Boyd","control theorist"] explicitly connect \(\lambda_2\) to mixing rates and diffusion-like processes, and use it as a design objective for adding edges to improve connectivity. citeturn10view0turn19view0

If you interpret “learning quality” partly as “new evidence on one concept efficiently supports inferential change elsewhere,” then algebraic connectivity is not a stretch—it is a formal proxy for whether the graph has narrow cuts that impede influence flow. citeturn10view0turn15search17

### Directed lattices complicate \(\lambda_2\), but don’t kill the idea

Your lattice is directed and typed. For general directed graphs, “algebraic connectivity” is not as clean: Laplacian eigenvalues can behave differently, and some definitions can even yield negative values depending on conventions. citeturn12search26turn18search23

Two pragmatic options (each with different semantics) are:

* **Use a symmetrized Laplacian** for the purpose “how integrated is the conceptual space?” and keep directionality for dependency logic elsewhere. This treats \(\lambda_2\) as an “integration potential” indicator. citeturn15search17turn10view0  
* **Use multiplex / multilayer Laplacians** where each edge type is a layer with its own weights, then analyze the supra-Laplacian spectrum. In multiplex diffusion, the slow time scale is governed by the smallest nonzero eigenvalues of the supra-Laplacian, often with \(\tau \pro reopen? Actually \tau \propto 1/\lambda_2\). citeturn12search0turn12search13

### What empirical learning research says about “better topology”

The educational literature doesn’t usually talk in Laplacian eigenvalues, but it does show that **richer interconnections** in knowledge representations correlate with learning outcomes:

* Concept maps are explicitly designed to represent concepts and relationships, with special emphasis on **cross-links** that connect different regions of knowledge; Novak-style concept mapping treats such links as important for meaningful integration. citeturn6search5turn3search16  
* A large-scale study of hundreds of learner-generated concept maps found qualitatively different structural patterns (e.g., “spoke” vs. “large-network”) and reported that more complex knowledge-structure patterns aligned with better learning achievement, while novices disproportionately showed “spoke” patterns. citeturn3search3  
* In spectral terms, “spoke-like” graphs tend to have fragile bottlenecks (low expansion), whereas richly cross-linked networks tend to reduce bottlenecks—exactly the kind of structural shift \(\lambda_2\) is sensitive to. This is an inference from spectral graph theory plus the observed structural patterns, not a direct empirical claim. citeturn15search17turn3search3turn10view0

image_group{"layout":"carousel","aspect_ratio":"16:9","query":["Fiedler vector graph partitioning visualization","concept map cross links example Novak","graph Laplacian eigenvalues diffusion visualization"],"num_per_query":1}

### What topology cannot tell you (and why that matters)

Topology-only metrics can mislead if you forget that **edges can be wrong**:

* A highly connected lattice can reflect coherent misconceptions just as well as coherent understanding. Your system needs semantic/behavioral validation in addition to structural metrics. citeturn25view0turn23view0  
* Some domains benefit from **modular** organization (strong within-cluster structure with sparse, correct bridges). A monotonic “more connected = better” metric will push toward over-linking, which can harm interpretability and pedagogy. citeturn10view0turn6search5  
* Even in network engineering, \(\lambda_2\) is a surrogate: it correlates with bottlenecks and synchronizability, but it is not identical to vertex/edge connectivity or robustness under all failure models. citeturn15search17turn10view0turn4search4

A good compromise is to treat learning-quality topology as **multi-objective**: track integration (\(\lambda_2\)), modular structure (community structure / conductance proxies), and sparsity costs A.K.A. model complexity. citeturn21view0turn15search17turn10view0

## Edge suggestion as an “optimal connectivity” product feature

### The math of “add the best edge” is known—and hard in the worst case

The product feature you’re aiming for is: “Given the current lattice, suggest *one or a few new conceptual connections* (via content or exercises) that most improve learning propagation and coherence.”

The clean proxy problem is: add \(k\) edges to maximize \(\lambda_2\). citeturn10view0  
But the exact combinatorial version is **NP-hard** (decision form and related optimization forms), shown in a short proof by entity["people","Damon Mosk-Aoyama","computer scientist"]. citeturn8view1

This is good news for product design: it justifies heuristics as “principled approximations” rather than “we didn’t do the math.”

### A practical and principled heuristic: Fiedler-vector edge addition

Ghosh & Boyd develop a greedy heuristic:

1) compute a Fiedler vector \(v\) for the current Laplacian \(L\),  
2) choose the candidate edge \((i,j)\) maximizing \((v_i - v_j)^2\),  
3) add it, and repeat.

Crucially, they justify this by first-order perturbation: when \(\lambda_2\) is isolated, the partial derivative of \(\lambda_2\) with respect to adding candidate edge \(l\sim(i,j)\) is \((v_i-v_j)^2\), so that quantity predicts the local gain in \(\lambda_2\). citeturn19view0

They also outline why this is computationally attractive for large sparse graphs: computing a single extremal eigenvector can be done efficiently (e.g., Lanczos), and it need not be extremely accurate if you only need relative ranking of candidate edges. citeturn19view0turn12search22

### Typed edges and “what kind of edge should I add?”

Because you have supports/depends-on/refines/extends, you likely want **type-specific conductances**: an “extends” edge might propagate different components of the 5D state than a “depends-on” edge.

A clean way to formalize this is as a **multilayer (multiplex) network**, with one layer per edge type and an interlayer coupling parameter controlling how strongly states cohere across types. Multiplex diffusion work constructs a supra-Laplacian whose spectrum governs diffusion time scales and shows that \(\lambda_2\)-like quantities determine the slow time scale \(\tau\propto 1/\lambda_2\), with regimes depending on coupling strength. citeturn12search0turn12search13

This gives you a principled lever: “depends-on edges get higher weight for propagating Precision and Latency, while ‘refines’ edges get higher weight for propagating Precision but lower for Bandwidth,” etc.—and you can empirically calibrate these weights by which choices best predict future probe outcomes. citeturn12search13turn21view2turn21view0

### Translating “add an edge” into pedagogy

In Pyri, you can’t literally add a cognitive edge; you add an **experience** likely to create it. Cognitive science gives you several empirically supported “edge-formation operators”:

* **Self-explanation**: prompting learners to generate explanations facilitates integration of new information with existing knowledge; the 1994 study by entity["people","Michelene Chi","cognitive scientist"] and colleagues is explicit that learning involves integration and that self-explaining supports it. citeturn11search0  
* **Elaborative interrogation (“why/how” prompts)**: often framed as prompting learners to connect an idea to other ideas in the lesson or to background knowledge; this is explicitly described as connection-making. citeturn11search9turn11search2  
* **Analogical mapping**: entity["people","Dedre Gentner","psychologist"]’s structure-mapping theory emphasizes mapping relational structure, not surface features—exactly the kind of “bridge” you want when connecting distant regions of a lattice. citeturn11search7

So the product loop can be: **graph heuristic chooses a pair of distant concepts \((i,j)\)** → the app generates or selects an activity that forces the reader to articulate, compare, or transfer structure between them → success criterion is that subsequent probes show increased coherence and faster propagation across that cut. citeturn19view0turn11search0turn11search7turn11search9

### Concrete example on a 24-node lattice

Assume your current graph has two clusters:

* Cluster A: narrative tracking, character goals, plot causality, anaphora  
* Cluster B: rhetorical devices, metaphor, tone, author intent

If the symmetrized \(\lambda_2\) is low, the Fiedler vector will roughly separate these clusters; the heuristic will often choose an \(i\in A\) and \(j\in B\) with maximal \((v_i-v_j)^2\). citeturn19view0turn15search17

Pyri could then propose a targeted bridge activity like: “Explain how tone (B) changes the inferred motivation of the character (A) in this paragraph,” which is a self-explanation/elaborative interrogation hybrid designed to instantiate the edge cognitively. citeturn11search0turn11search9

## Graph growth and phase transitions in connectivity

Your prompt asks whether there are “phase transitions” as the lattice evolves. In random-graph theory, the canonical result is that connectivity exhibits a sharp threshold in the Erdős–Rényi \(G(n,p)\) model around \(p\approx \frac{\log n}{n}\). citeturn20search3turn20search1  
Work specifically on algebraic connectivity near the connectivity threshold (for \(p=p_0\frac{\log n}{n}\)) makes that link explicit and studies \(\lambda_2\) behavior in this regime. citeturn20search1

You should not assume your knowledge lattice grows like \(G(n,p)\). Human semantic/knowledge networks often show non-random structure; classic modeling of semantic network growth reports small-world/scale-free-like features and plausible generative mechanisms (e.g., preferential attachment / incremental growth). citeturn2search3

However, two **design-relevant** takeaways survive the mismatch:

* Early connectivity improvements can be disproportionately valuable: Ghosh & Boyd note (via convex relaxation behavior) that the gains from the first few well-chosen edges can be much larger than later additions—an “early edges matter more” effect aligned with diminishing returns. citeturn10view0turn19view0  
* Bottlenecks dominate diffusion/propagation time scales: whether the network is random or structured, sparse cuts produce slow mixing; spectral methods are precisely tuned to detect and address these cut bottlenecks. citeturn15search17turn10view0turn19view0

## Has anyone already “done graph theory” on mental models?

### Johnson–Laird: mental models as possibility structures, not graphs per se

Johnson–Laird’s formalism is about reasoning over **sets of possibility models**, with strong emphasis on what is represented vs. omitted (“principle of truth”), search for counterexamples, and computational intractability under combinatorial explosion. citeturn23view0  
It is naturally compatible with graph representations (models as nodes, transformations as edges), but the canonical mental-model theory literature is not primarily a spectral-graph-theory enterprise. The bridge is conceptual: “structure corresponds to structure,” and models are manipulated under constraints. citeturn23view0turn24view0

### Kintsch: Construction–Integration is already a network-and-diffusion model

entity["people","Walter Kintsch","cognitive psychologist"]’s Construction–Integration (CI) model explicitly constructs “a network of interrelated items,” then integrates it into a coherent structure via spreading activation / relaxation-like processes, with a knowledge base conceptualized as an associative network and meaning described as context-dependent and incomplete. citeturn25view0

If Pyri needs a cognitively grounded propagation model, CI is one of the most direct precedents: “construction” generates many candidates (including irrelevant ones), then “integration” selects coherence via network dynamics. citeturn25view0  
What CI does *not* immediately give you is spectral design objectives like “maximize \(\lambda_2\)”—but it gives you a mechanistic justification for **diffusion-like propagation of activation/credence**, which is exactly what makes spectral connectivity meaningful. citeturn25view0turn19view0

### Cognitive maps and network text analysis: graph representations of mental models exist, but with different lineage

There is a substantial “cognitive mapping / mental model elicitation” tradition that explicitly represents mental models as **networks (maps) of concepts and relations**, often extracted from text or interviews, then compared using graph/network measures.

Even when the original 1992 Social Forces paper is paywalled, multiple open sources summarize and operationalize the methodology:

* An ERIC record describes the approach as computer-based extraction and comparison of mental-model maps from written/spoken texts. citeturn30search2  
* A 1997 working-paper style PDF by entity["people","Kathleen Carley","social scientist"] describes extracting individual and team mental models as cognitive maps, locating similarities, and combining maps, explicitly building on Carley & Palmquist (1992). citeturn30search13  
* The AutoMap technical report by entity["people","Jana Diesner","computational social scientist"] and Carley presents a “network text analysis” tool that extracts and compares mental models from texts, encoding links and building networks for computational analysis. citeturn30search7  
* A “coding choices” document explicitly notes that Carley & Palmquist (1992) provide details on theoretical and procedural bases for map analysis, reinforcing that this is a graph-theoretic mental-model methodology (even when you can’t access the canonical PDF). citeturn30search19

This literature is extremely relevant to Pyri because it shows (i) “mental models as graphs” is already operationalized, and (ii) people do **quantitative comparisons** of such graphs. citeturn30search13turn30search7  
The gap is that most of this work is aimed at *elicitation and comparison*, not *adaptive assessment and intervention selection under tight probing budgets*.

## Synthesis: a coherent research agenda for Pyri

A defensible “unified theory” for your product can be structured as:

### A probabilistic lattice with graph-structured priors

Maintain a belief distribution \(q(m)\) over all node states \(m=\{m_v\}\). Use the graph as a **structured prior**: adjacent nodes should have related states, but not identical. In classical graph learning, a Laplacian regularizer \(\sum_{(i,j)} w_{ij}(m_i-m_j)^2 = m^\top L m\) encodes smoothness; this ties the propagation mechanism directly to Laplacian operators and their spectra. citeturn15search17turn10view0

This makes \(\lambda_2\) meaningful as a property of the *prior geometry* and the *propagation dynamics*.

### Probe and intervention selection as active inference

View probes/interventions as “actions” chosen to reduce uncertainty and improve performance:

* Friston-style formulations explicitly frame action as selecting samples that conform to predictions and perception as updating beliefs—both reducing prediction error/free energy. citeturn21view2turn21view0  
* Operationally for Pyri: choose the next 1–2 probes that maximize expected information gain about the lattice *subject to a user-experience cost constraint*, then update beliefs and propagate via the graph prior. citeturn21view0turn21view3

This is where your five properties can become **control variables**:
*Precision* governs how aggressively evidence propagates; *Latency* reflects convergence; *Bandwidth* captures informativeness of probes; *Sensitivity* predicts where a probe will move beliefs. citeturn21view2turn21view0turn19view0

### Edge suggestions as “connectivity augmentation + pedagogy operator”

Treat “suggest an edge” as: pick a pair \((i,j)\) that would most improve propagation (e.g., raise \(\lambda_2\) or reduce a cut), then instantiate it via an instructional operator (self-explanation, elaborative interrogation, analogy, etc.). citeturn19view0turn11search0turn11search9turn11search7

Because the exact optimization is NP-hard, a greedy Fiedler-based heuristic is a principled, scalable centerpiece, with multiplex variants letting you choose the *type* of connection to prioritize. citeturn8view1turn19view0turn12search13

### Predictions that make the framework falsifiable

If the lattice topology is truly “about learning,” you can test these directional predictions:

* **Integration metrics should improve with learning**: as the reader develops, maps should shift away from spoke-like structures toward richer cross-linking, consistent with concept-map evidence; spectrally, bottlenecks should weaken (often increasing \(\lambda_2\) or reducing extreme modular separation). citeturn3search3turn6search5turn15search17  
* **Bridging interventions should accelerate propagation**: activities chosen to connect across the Fiedler cut (high \((v_i-v_j)^2\)) should produce larger downstream belief updates than same-effort within-cluster practice—because they target the structural bottleneck. citeturn19view0turn11search0turn11search9  
* **Automaticity should track posterior entropy and latency**: if you operationalize Automaticity as low entropy + low response-time variance, it should improve as beliefs sharpen and convergence speeds up. citeturn21view2turn23view0turn21view3

None of these are guaranteed truths; they are testable consequences that will tell you whether \(\lambda_2\)-style topology is merely pretty math or a real product signal.

### Practical feasibility for 100–1000 nodes

For your graph sizes, the most practical implication is that you do not need heavyweight ML to start:

* Computing a Fiedler vector for sparse graphs is a standard numerical task; NetworkX even exposes it (though you may want a faster dedicated sparse eigensolver in production). citeturn12search22turn19view0  
* Laplacian-based methods scale well and have mature solver theory (Spielman-style spectral graph tools, Laplacian solver literature), making them attractive for real-time or near-real-time updates. citeturn12search23turn13search27  
* The “edge suggestion” piece is inherently heuristic and can run without large datasets; the pedagogy operator (generation of bridging explanations/questions) is where data and/or strong language models become valuable—but the graph-theoretic selection itself is analytic. citeturn19view0turn11search2turn11search0

The deepest architectural risk is semantic validity: topology can propose “bridge these nodes,” but only a semantically grounded system can ensure the bridge is *true* and instructionally appropriate. Kintsch’s CI model is a reminder that construction can generate many candidates, but integration must suppress incoherent ones—your app will need an “integration gate” too. citeturn25view0turn21view2