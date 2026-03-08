# Demo Scene: Plato's Meno — Wolf Meeting
## January 30, 2026

**Purpose:** End-to-end demo script for the Dr. Wolf meeting. This document specifies exactly what needs to be built, what the reader's existing lattice looks like, what the shadow graph contains, and the precise interaction flow.

**Duration:** ~10 minutes

---

## PART 1: PREREQUISITES (Build Before Meeting)

### 1A. Load the Meno into Pyri

- Source: Project Gutenberg — Plato's *Meno*, translated by Benjamin Jowett
  - URL: https://www.gutenberg.org/ebooks/1643
- Load the full text as an epub/PDF into Pyri's library
- The book should appear in the Library view alongside "A Brief History of Intelligence"
- Ensure all sections are navigable in the Table of Contents panel

### 1B. Reader Profile (User Sketch)

This is NOT a cold start. The reader (you) has an existing profile and lattice from reading Johnson-Laird's *Mental Models*.

```json
{
  "name": "Haihao",
  "background": "Software engineer and entrepreneur building Pyri, a reading companion based on mental models theory",
  "goals": [
    "Understand Plato's theory of knowledge (anamnesis/recollection)",
    "Compare Plato's nativism with Johnson-Laird's constructivism",
    "Explore the Socratic method as a model for AI-assisted learning"
  ],
  "familiarity": {
    "philosophy": "intermediate — read Plato's Meno in Catherine Project seminar",
    "cognitive_science": "deep — currently reading Johnson-Laird's Mental Models (Ch 15)",
    "epistemology": "intermediate — familiar with nativism vs constructivism debate"
  },
  "reading_style": "Makes cross-textual connections; challenges author's assumptions; connects theory to Pyri design",
  "currently_reading": "Johnson-Laird, Mental Models (1983), Chapter 15"
}
```

### 1C. Existing Lattice (Reader's Pre-Existing Mental Models)

**Source:** Neo4j Aura graph (instance: `mental-models-lattice`). 71 nodes total.

**Key design principle:** There is no longer a PKG/Lattice distinction. Every concept the reader is aware of IS a mental model — even faint awareness shapes how you interact with the world. The five properties (sensitivity, bandwidth, automaticity, precision, latency) express HOW developed each model is, from "barely aware" to "fully internalized."

#### Loading Strategy

1. **Load ALL 71 nodes from Neo4j** as a unified lattice
2. **24 existing Lattice nodes** — keep their current five-property values (already calibrated from reading sessions)
3. **47 existing PKG nodes** — assign default properties based on `exposure_level`:

| Exposure Level | Sensitivity | Bandwidth | Automaticity | Precision | Latency | Meaning |
|---|---|---|---|---|---|---|
| `skimmed` | 0.15 | 0.1 | 0.0 | 0.1 | 0.15 | Vaguely aware this exists |
| `read` | 0.3 | 0.25 | 0.0 | 0.25 | 0.3 | Can recognize when stated; can't apply |
| `engaged` | 0.5 | 0.4 | 0.2 | 0.4 | 0.4 | Have worked with it; starting to connect |
| `integrated` | 0.7 | 0.6 | 0.4 | 0.6 | 0.6 | Actively use; connected to other models |

4. **Unified lattice file:** `unified-lattice.json` (created 2026-01-30) — contains all 71 nodes with properties assigned. Load this file directly.

5. **Key existing node for the demo:** `lattice-022` "Constructed Concepts from Innate Primitives (Anti-Platonic Nativism)" already covers the Construction vs Nativism theme. This node has properties (sensitivity: 0.8, bandwidth: 0.8, automaticity: 0.5, precision: 0.8, latency: 0.6) — the reader has a developed position on this. The demo moment shows this node getting ACTIVATED and UPDATED when the reader challenges Plato's Meno.

#### Key Nodes for the Demo Moment

These existing Lattice nodes are the ones that get activated during the Meno interaction — they are the J-L knowledge that creates the "surprise" when the reader challenges Plato:

| Node | Name | Avg Properties | Role in Demo |
|---|---|---|---|
| lattice-003 | Cognition as Model Management | ~0.76 | Core belief that cognition = model construction |
| lattice-005 | Bayesian Updating as Cognitive Foundation | ~0.73 | Learning = incremental updating, not recollection |
| lattice-014 | Three Levels of Discourse Comprehension | ~0.74 | Deep reading = Level 3 = situation model building |
| lattice-016 | Four Procedures for Model Construction | ~0.68 | How models are BUILT (not recalled) |
| **lattice-020** | **Construction vs Nativism** | **~0.44** | **LOW — this is the node that gets dramatically updated** |

**Key point for demo:** lattice-020 starts with LOW properties (avg ~0.44). After the Meno interaction where the reader challenges Socrates' nativism using J-L's constructivism, this node's properties jump significantly — demonstrating mental model growth in real time.

#### Implementation Notes

- Use the Neo4j export or `lattice.json` + `pkg.json` as source data
- Relabel all PKG nodes as Lattice nodes in the Pyri Knowledge Graph view
- Apply the exposure_level → properties mapping to populate the five scores
- The Knowledge Graph visualization should show all 71+ nodes as a unified graph
- Nodes with higher properties should appear larger/brighter; low-property nodes appear smaller/fainter

---

## PART 2: SHADOW GRAPH (Pyri's Pre-Read of the Meno)

When the Meno is loaded, Pyri pre-reads the full text and constructs a shadow graph — the target mental models it expects the reader to build. Here are the shadow graph nodes for the key sections.

### Shadow Graph Nodes

```json
{
  "shadow_nodes": [
    {
      "id": "shadow-meno-001",
      "name": "The Paradox of Inquiry (Meno's Paradox)",
      "type": "concept",
      "definition": "How can you search for something you don't know? If you know it, you don't need to search. If you don't know it, you won't recognize it when you find it. Meno poses this at 80d-e.",
      "section": "80d-80e",
      "properties": {
        "sensitivity": 0.3,
        "bandwidth": 0.3,
        "automaticity": 0.0,
        "precision": 0.3,
        "latency": 0.3
      },
      "expected_reader_behavior": "Reader should find this puzzling and want to resolve it. This is the engine of the dialogue."
    },
    {
      "id": "shadow-meno-002",
      "name": "Theory of Recollection (Anamnesis)",
      "type": "concept",
      "definition": "Socrates' answer to the paradox: the soul is immortal and has already learned everything in previous lives. Learning is not acquiring new knowledge but 'recollecting' what the soul already knows. Knowledge is innate.",
      "section": "81a-86c",
      "properties": {
        "sensitivity": 0.35,
        "bandwidth": 0.3,
        "automaticity": 0.0,
        "precision": 0.3,
        "latency": 0.3
      },
      "expected_reader_behavior": "Reader will likely absorb this as 'what Plato/Socrates believed.' Shadow graph ASSUMES the reader accepts or notes the claim without challenging it from an external framework.",
      "pyri_assumption": "ABSORB — reader processes this as historical philosophy, not as a live claim to contest"
    },
    {
      "id": "shadow-meno-003",
      "name": "Slave Boy Demonstration",
      "type": "concept",
      "definition": "Socrates demonstrates recollection by leading an uneducated slave boy through geometric reasoning (doubling a square). The boy arrives at correct answers through questioning alone, which Socrates claims proves the knowledge was innate.",
      "section": "82b-85b",
      "properties": {
        "sensitivity": 0.4,
        "bandwidth": 0.35,
        "automaticity": 0.0,
        "precision": 0.35,
        "latency": 0.3
      },
      "expected_reader_behavior": "Reader should follow the geometric reasoning and understand why Socrates interprets it as evidence for recollection."
    },
    {
      "id": "shadow-meno-004",
      "name": "True Belief vs Knowledge",
      "type": "concept",
      "definition": "At the end of the dialogue, Socrates distinguishes between true belief (correct but unstable) and knowledge (true belief 'tethered' by reasoning/explanation). Knowledge is true belief with an account (logos).",
      "section": "97a-98b",
      "properties": {
        "sensitivity": 0.3,
        "bandwidth": 0.3,
        "automaticity": 0.0,
        "precision": 0.3,
        "latency": 0.3
      },
      "expected_reader_behavior": "Reader should see this as foundational to epistemology — the JTB (justified true belief) tradition starts here."
    },
    {
      "id": "shadow-meno-005",
      "name": "Socratic Method as Pedagogical Tool",
      "type": "concept",
      "definition": "The method of questioning rather than telling — eliciting understanding through carefully sequenced questions rather than direct instruction.",
      "section": "throughout",
      "properties": {
        "sensitivity": 0.5,
        "bandwidth": 0.4,
        "automaticity": 0.1,
        "precision": 0.4,
        "latency": 0.4
      },
      "expected_reader_behavior": "Reader likely has prior familiarity with 'Socratic method' as a concept. Should deepen here."
    }
  ],

  "shadow_edges": [
    {"from": "shadow-meno-001", "to": "shadow-meno-002", "type": "resolves", "label": "Recollection resolves the paradox"},
    {"from": "shadow-meno-002", "to": "shadow-meno-003", "type": "demonstrated_by", "label": "Slave boy demonstrates recollection"},
    {"from": "shadow-meno-003", "to": "shadow-meno-005", "type": "exemplifies", "label": "Slave boy scene IS the Socratic method"},
    {"from": "shadow-meno-002", "to": "shadow-meno-004", "type": "leads_to", "label": "Recollection raises true belief vs knowledge"},
    {"from": "shadow-meno-005", "to": "shadow-meno-002", "type": "serves", "label": "Method serves the nativist theory"}
  ]
}
```

### Critical Shadow Graph Assumption

**shadow-meno-002 (Theory of Recollection) has `pyri_assumption: "ABSORB"`**

This means: Pyri expects the reader to process Socrates' nativism as a philosophical position to understand, NOT as a claim to challenge with external theory. The shadow graph does NOT predict that the reader will bring Johnson-Laird's constructivism into dialogue with Plato.

**This is the surprise that makes the demo work.**

---

## PART 3: THE DEMO FLOW (What Happens Live)

### Step 0: Setup (Before Wolf Sees Anything)
- Meno is loaded in Pyri library
- Reader profile and existing lattice are in place
- Shadow graph has been generated from pre-reading
- You've already read through sections leading up to the slave boy passage
- Table of Contents shows green checkmarks on earlier sections

### Step 1: Show the Library (30 seconds)

Open the Library view. Wolf sees the Pyri interface — clean, book-focused.

**Say:** "This is Pyri. It's a reading companion, not a note-taking app. Let me show you what I'm reading."

Click on the Meno to open it.

### Step 2: Show the Reading Interface (30 seconds)

The Meno opens in the reading interface. Left panel: Table of Contents. Center: text. Right panel: Ask Pyri / Notes / Objectives.

**Say:** "When I loaded the Meno, Pyri did something in the background — it pre-read the entire text and built what we call a shadow graph. These are the mental models Pyri expects me to build as I read."

### Step 3: Show the Shadow Graph / Objectives (1 minute)

Switch to the Objectives tab on the right panel. Show the reading objectives Pyri generated.

**Say:** "Based on my profile — Pyri knows I'm reading Johnson-Laird, that I'm interested in constructivism, that I read the Meno in a Catherine Project seminar — it generated these objectives. But notice: even knowing all that, Pyri still EXPECTED me to simply absorb Socrates' claim that knowledge is innate. It built a shadow graph that assumes I'd process recollection theory as historical philosophy."

### Step 4: Navigate to the Slave Boy Passage (30 seconds)

Scroll or navigate to the slave boy passage (82b-85b). The text shows Socrates questioning the boy about geometry.

**Say:** "Here's where it gets interesting. This is the slave boy scene — probably the most famous demonstration of the Socratic method. Socrates leads an uneducated boy to discover geometric truths through questioning alone."

### Step 5: Highlight a Key Passage (1 minute)

Highlight the passage where Socrates concludes that the boy "already knew" — the claim that knowledge is recollection, not construction.

A passage like: *"Without anyone having taught him, and only through questions being put to him, he will understand, recovering the knowledge from within himself."*

**Say:** "Socrates says the boy already had this knowledge — he just needed questioning to 'recollect' it. This is the nativist position: knowledge is innate."

### Step 6: The Pyri Chat (2-3 minutes)

Switch to the "Ask Pyri" tab. Type colloquially — this is a real reading interaction, not a formal query.

**You type:** Wait — Socrates is saying the boy already knew this? I've been reading Johnson-Laird and he says the opposite. Knowledge is built, constructed through interaction. It doesn't just sit there waiting to come out. What's going on here?

**Pyri responds:**

> You've hit a deep tension. Socrates' argument is logical: the boy was never taught geometry, yet through questioning he arrives at the right answer. Socrates concludes the knowledge must have been innate — there's no other explanation.
>
> But Johnson-Laird offers an alternative Socrates didn't have. Look at what's actually happening: the boy guesses wrong, Socrates asks him to check, the boy sees the error and revises. Through J-L's four procedures, that's: start a model, add a constraint, integrate the contradiction, revise. The boy is *constructing* the knowledge on the spot — from innate primitives like spatial intuition and equality, but assembling a new insight that didn't exist before the dialogue.
>
> So Socrates had a blind spot: he assumed "not taught" means "already knew." J-L says there's a third possibility — "built it right there, guided by the questions."

**You type:** So Plato's logic isn't wrong — he just missed an alternative. The building blocks are innate, but the assembly is new. That's the constructivist move.

**Pyri responds:**

> Exactly. And that reframes the Socratic method itself: the questioning isn't unlocking hidden knowledge — it's scaffolding real-time construction. You're using his method while disagreeing with his theory. Which is essentially what Pyri does.

**You type:** I'm bringing this to my Catherine Project seminar on Monday.

### Step 7: Show the Mental Model Update (1-2 minutes)

After the Pyri conversation, show what changed:

**Say:** "Now look at what happened to my mental models."

Show the Knowledge Graph view. Point out:

1. **lattice-022 (Constructed Concepts from Innate Primitives) properties UPDATED:**
   - sensitivity: 0.8 → 0.9 (now detects this distinction across novel texts)
   - bandwidth: 0.8 → 0.85 (holding both Plato and J-L positions with the Meno evidence)
   - automaticity: 0.5 → 0.65 (applied it spontaneously to a novel text without prompting)
   - precision: 0.8 → 0.85 (can now articulate Socrates' blind spot specifically)
   - latency: 0.6 → 0.75 (faster — the Meno case is now a ready example)

2. **Shadow graph updated:** shadow-meno-002 (Theory of Recollection) now has a note: "Reader brought external framework (J-L constructivism) — exceeded shadow graph expectation. Reader does NOT simply absorb nativist claim; actively contests it."

3. **New edge created:** lattice-022 ↔ shadow-meno-002 (cross-textual connection: mental models theory applied to evaluate Plato)

**Say:** "Pyri expected me to absorb Socrates' claim — that's what the shadow graph predicted. Instead I challenged it with Johnson-Laird. That surprise is the signal. It tells Pyri that real thinking happened — not just reading."

### Step 8: The Philosophical Payoff (30 seconds)

**Say:** "The irony is: Pyri uses the Socratic method — guided questions, not direct answers — while siding with Johnson-Laird's theory that knowledge is constructed, not innate. We use Socrates' method while disagreeing with his explanation of why it works."

---

## PART 4: WHAT WOLF SEES (Summary)

In 10 minutes, Wolf has witnessed:

1. **Pyri's architecture** — pre-reading, shadow graphs, reader profiles, existing mental models
2. **A live reading interaction** — not scripted, not a quiz, but genuine intellectual engagement
3. **Cross-textual thinking** — the reader bringing Johnson-Laird to bear on Plato
4. **The shadow graph surprise** — Pyri expected absorption, got construction. The system adapted.
5. **Mental model measurement** — properties updating in real time based on demonstrated understanding
6. **The deepest possible meta-level** — a constructivist tool reading a nativist text, demonstrating constructivism through Socratic method

This is not a product demo. This is an intellectual performance that demonstrates Pyri's thesis by LIVING it.

---

## PART 5: TRANSITION TO DISCUSSION

After the demo, transition with:

"Before I ask for your thoughts, I want to be honest about what keeps me up at night. There are two questions I can't answer on my own — and they're the reason I wanted this conversation."

**Question 1 (Embodiment):** "My framework is cognitive — models, updating, Bayesian priors. But your work shows deep reading is also embodied and emotional. Am I missing a dimension that matters?"

**Question 2 (Theory pluralism):** "I've landed on Johnson-Laird as the foundation, but there's Kintsch, van Dijk, Zwaan, Graesser. Am I building on the right base, or am I over-indexed on one theorist?"

Then stop talking. Let her respond. Write down what she says.

---

## TECHNICAL REQUIREMENTS CHECKLIST

- [ ] Meno loaded from Gutenberg into Pyri library
- [ ] Reader profile configured with sketch above
- [ ] Existing lattice nodes loaded (at minimum: lattice-003, lattice-005, lattice-014, lattice-016, lattice-020)
- [ ] Shadow graph generated for Meno with 5 nodes above
- [ ] Shadow graph node shadow-meno-002 has `pyri_assumption: "ABSORB"` flag
- [ ] Pyri chat can handle the cross-textual question about J-L vs Plato
- [ ] Knowledge Graph view shows lattice-020 with property values
- [ ] Property update mechanism works (lattice-020 updates after conversation)
- [ ] Shadow graph can show "surprise" annotation when reader exceeds expectations
- [ ] Objectives tab shows Meno-specific reading objectives
- [ ] Table of Contents navigation works for jumping to slave boy passage
- [ ] Earlier sections show green checkmarks (already read)

---

*Created January 30, 2026*
*For Dr. Maryanne Wolf meeting, 5:00 PM*
