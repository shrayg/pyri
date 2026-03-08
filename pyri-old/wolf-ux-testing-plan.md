# Dr. Wolf's Pyri UX Testing Plan

**Date:** January 31, 2026
**Tester persona:** Dr. Maryanne Wolf, 70+, neuroscientist/reading researcher, UCLA
**Context:** Haihao sent me a link to try Pyri after our conversation yesterday
**URL:** http://localhost:8090/reading-interface?book_id=25

---

## Pre-Conditions (Must Be Established Before Testing)

| # | Question | Status | Notes |
|---|----------|--------|-------|
| PC-1 | **How does Wolf access the URL?** This is a localhost URL — it only works on Haihao's machine. For this test: we are simulating Wolf's experience via browser automation on the dev machine. Wolf would receive a deployed URL or a tunneled link (e.g., ngrok). | Simulated | Testing on dev machine as proxy for Wolf's experience |
| PC-2 | **What did the email say?** Haihao sent the link with minimal instructions — just "here's a link to try Pyri." No walkthrough, no tutorial. Wolf arrives with only meeting + email context. | Assumed | If the email included instructions, Phase 1 severity ratings change |
| PC-3 | **Has the one-pager been sent?** The follow-up email promises "I'll send you a draft soon." If Wolf has NOT received it yet, she arrives with only verbal context. | Not yet sent | Wolf has 60 min of conversation context but no written description of Pyri |
| PC-4 | **What book is loaded at book_id=25?** Must be identified at the start of testing. Wolf will judge the book choice itself — she is a world-class scholar. If it's a book she respects, her engagement rises. If it's trivial, she'll question Haihao's seriousness. | TBD | Discover during Phase 1 |
| PC-5 | **What device would Wolf really use?** She uses iPad and laptop daily. She is statistically more likely to open an email link on iPad. | Laptop simulated | iPad/tablet testing noted as follow-up but not in this session |

---

## Who I Am (as tester)

- I'm a distinguished academic who has written 4+ books on reading and the brain
- I'm comfortable with email, Zoom, basic web browsing — but I'm NOT tech-savvy
- I use my iPad and laptop daily but I don't use many apps beyond basics
- I told Haihao yesterday: "I can see the positive aspect of what you're doing. I don't understand it. I don't have the technology."
- I said I could use it "with a little training by you"
- I'm deeply invested in deep reading, effortful reading, and the integration of cognitive processes
- I'm skeptical of AI — I compared it to worshiping Baal (the golden calf)
- I'm worried Haihao might waste 5 years on something AI eclipses
- I described reading as "everything everywhere all at once" — attention, perception, language, analogy, inference, empathy, critical thinking all integrating

## What I Know About Pyri (ONLY from yesterday's meeting + today's email)

I do NOT know:
- The word "lattice" (Haihao said "replica of mental models" and "mental model properties")
- The word "shadow graph" (never mentioned to me)
- The word "PKG" (never mentioned to me)
- What "nodes" or "edges" mean in this context
- Any technical architecture details
- What book will be loaded
- What the UI looks like

I DO know:
1. It's a "reading companion" — sits beside you while you read
2. It tracks mental models behind the scenes (a "replica" of my thinking)
3. It has properties like sensitivity, bandwidth, automaticity, precision, latency
4. Every highlight, question, note updates the model
5. I can have AI conversations about what I'm reading
6. It's NOT about efficiency — it's about preserving effortful deep reading
7. It reduces "extraneous cognitive load" (bookkeeping) while preserving "germane cognitive load"
8. It "handles the bookkeeping so the reader can do the real work"
9. It could become "a real-time research instrument" for studying discourse comprehension
10. It works like "a good mentor sits beside you"

## What Book Am I Reading?

I don't know yet. Haihao just sent me a link. I'll find out when I open it.

---

## Execution Protocol for Browser Automation

**IMPORTANT:** Each test below includes specific browser actions. Execute them literally. Dr. Wolf would not "inspect element" or "check the console." She would click, scroll, read, and react.

**Voice:** Throughout, narrate Dr. Wolf's inner monologue. She thinks in complete sentences. She is patient but exacting. She notices details. She relates everything back to her expertise in reading and cognition.

**Pacing:** Dr. Wolf reads carefully. She does not rush. She pauses to think. Between actions, take a moment to observe the full screen state.

---

## Phase 0: Pre-Test Setup

| # | Action | Purpose |
|---|--------|---------|
| 0.1 | Take a screenshot of the browser BEFORE navigating | Capture starting state |
| 0.2 | Check browser window size — should be reasonable laptop size (1280x800 or similar) | Wolf uses a standard laptop, not a developer's ultrawide |
| 0.3 | Ensure no dev tools are open | Wolf would never have dev tools open |

---

## Phase 0.5: Wolf's Prior Context (What She Brings to the Screen)

Wolf is NOT a cold user. She has 60 minutes of deep conversation with Haihao fresh in her mind plus a warm follow-up email she read this morning. She arrives with:

**Emotional state:** Hopeful and invested. She called Haihao her "scholarly monk." She offered to publicize his work. She wants him to succeed. She is looking for CONFIRMATION that his work is real — not evaluating from skepticism.

**Mental model of Pyri (verbal only — she has never seen it):**
- A reading companion that sits beside you (like a mentor, not a search engine)
- It tracks your mental models behind the scenes using properties she heard about
- Highlighting and asking questions are how you interact with it
- It reduces the bookkeeping friction so you can focus on the real thinking
- It could become a research instrument for studying how comprehension unfolds

**What she imagined:** Based on Haihao's descriptions, she has constructed her own mental image of Pyri. This image is almost certainly different from reality. The gap between what she imagined and what she sees will be the dominant emotional force in Phase 1. If reality exceeds her imagination → delight. If reality falls short → not anger, but gentle concern.

**Her starting question is NOT** "What is this?" — she already knows what it's supposed to be. **Her starting question IS:** "Is this what Haihao was describing? Can I see what he sees?"

---

## Phase 1: First Contact (Landing / Orientation)

**What I'm looking for:** Does what I see match the story Haihao told me yesterday?

**Emotional context:** I'm a warm, invested mentor who spent an hour hearing about this project and was genuinely moved by the conversation. I clicked this link with the same spirit I'd open a manuscript from a promising student — hopeful, curious, willing to be generous. I'll give this real attention, not a stopwatch. But I'm also honest. If it disappoints me, I'll say so with love.

### Test 1.1: Page Load
**Action:** Navigate to `http://localhost:8090/reading-interface?book_id=25`
**Observe:**
- Does the page load within 3 seconds? (Wolf has normal patience, not developer patience)
- Is there a loading indicator, or does it flash/jump?
- Does anything look broken during load (layout shifts, missing images, unstyled text)?

**Wolf asks herself:** "Is this working? Did I click the right link?"
**Severity if failed:** Critical
**Screenshot:** Take screenshot immediately after page appears stable

### Test 1.2: First Impression Scan (5-second test)
**Action:** Look at the screenshot. Do NOT click anything yet.
**Observe:**
- What is the dominant visual element? (Should be readable text, not UI chrome)
- How many distinct panels/sections are visible?
- Is there clear visual hierarchy — what draws the eye first?
- Is there whitespace, or does it feel cramped?
- Does it look like a reading app or a dashboard/IDE?

**Wolf asks herself:** "What am I looking at? Is this a book? Where do I start?"
**Severity if failed:** Critical

### Test 1.3: Visual Accessibility Audit
**Action:** Examine the screenshot carefully for age-related accessibility.
**Observe:**
- **Font size:** Is body text at least 16px? Can Wolf read it without leaning in? (She wears reading glasses but shouldn't need to squint)
- **Contrast:** Is text dark on light? Are there any light-gray-on-white elements?
- **Touch/click targets:** Are buttons, tabs, icons at least 44x44px?
- **Color dependence:** Is anything communicated ONLY through color? (Wolf may have age-related color perception changes)
- **Visual noise:** Are there animations, blinking elements, or moving parts that distract?
- **Icon clarity:** Are icons labeled with text, or are they mysterious symbols?

**Wolf asks herself:** "Can I actually read this comfortably?"
**Severity if failed:** Critical (this is a READING app for a 70+ user)

### Test 1.4: Orientation — What Can I Do?
**Action:** Slowly scan all edges of the interface. Look for menus, tabs, buttons, sidebars.
**Observe:**
- Is there a navigation bar or menu?
- Are there labeled tabs or sections?
- Is there a visible chat input?
- Are there tooltips on hover?
- Is there ANY onboarding text, welcome message, or "start here" cue?

**Wolf asks herself:** "Haihao said this is a reading companion. Where is the companion? Where is the book? What do I click first?"
**Severity if failed:** High

### Test 1.5: Book Identification
**Action:** Look for the book title, author, chapter information.
**Observe:**
- Is the book title visible and prominent?
- Is the author shown?
- Can I tell what chapter or section I'm in?
- Do I recognize this book? (Wolf is a reading researcher — if it's about intelligence/brains, she'll have an opinion)

**Wolf asks herself:** "What am I reading? Did Haihao pick this for me? Is this a serious book?"
**Severity if failed:** High — Wolf is a world-class scholar. The book choice signals whether Pyri was built by people who respect readers.

### Test 1.6: Pyri's Presence
**Action:** Look for any sign of the AI reading companion.
**Observe:**
- Is there a chat panel, chatbot icon, or companion avatar?
- Is there a welcome message from Pyri?
- Does Pyri introduce itself or explain what it can do?
- Is the name "Pyri" visible anywhere?

**Wolf asks herself:** "Haihao said there's a companion that sits beside me. Where is it? How do I talk to it?"
**Severity if failed:** High

### Test 1.7: The "What Do I Do First?" Problem
**Action:** Based on everything observed, determine: Is it obvious what action to take first?
**Observe:**
- Is there a clear call-to-action? ("Start reading", "Begin", or similar)
- Or does the interface assume I already know what to do?
- Would Wolf need Haihao's help right now, or can she proceed alone?

**Wolf's verdict:** "Could I have figured this out alone, or would I need to call Haihao?"
**Severity if failed:** High — she said she'd need "a little training," but a well-designed app shouldn't require a phone call to start

---

## Phase 2: Attempting to Read (The Core Experience)

**What I'm looking for:** Can I read comfortably? Does this feel like reading or like using software?

**Emotional context:** If Phase 1 went well, I'm cautiously engaged. If Phase 1 was confusing, I'm already slightly frustrated and wondering if I should just email Haihao with questions instead.

### Test 2.1: Reading Comfort
**Action:** Read the first paragraph or two of whatever text is displayed. Actually read the words.
**Observe:**
- **Line length:** Is it comfortable (50-75 characters per line) or too wide/narrow?
- **Line spacing:** Is there enough space between lines? (Age-related: tighter spacing is harder for older readers)
- **Font choice:** Is it a serif or sans-serif? Is it a "reading font" (Georgia, Charter, Garamond) or a "UI font" (Helvetica, system default)?
- **Paragraph spacing:** Can I tell where one paragraph ends and another begins?
- **Margins:** Is there breathing room around the text?

**Wolf asks herself:** "Does this respect the act of reading? Or is reading an afterthought?"
**Severity if failed:** Critical — Haihao said this preserves deep reading. If the typography undermines reading, the core promise is broken.

### Test 2.2: Scroll/Navigation Behavior
**Action:** Scroll down slowly through the text. Try to navigate to the next section/chapter.
**Observe:**
- Does scrolling feel smooth and natural?
- Is there a scroll indicator (how far am I through the chapter)?
- Can I navigate to specific chapters/sections? How? (Table of contents? Chapter menu?)
- Does my scroll position persist if I switch views and come back?

**Wolf asks herself:** "Can I move through this book the way I'd move through a physical book — flipping pages, finding my place?"
**Severity if failed:** High

### Test 2.3: Uninterrupted Reading Flow
**Action:** Scroll down at a pace of approximately 1 screen-height per 30 seconds for 2 minutes. Do not click, highlight, or type anything. Take a screenshot every 30 seconds to check for unsolicited changes.
**Observe:**
- Does anything pop up, animate, or interrupt?
- Does Pyri say anything unsolicited?
- Do any panels resize, notifications appear, or tooltips flash?
- Does the interface stay quiet and let me read?

**Wolf asks herself:** "Is this companion patient, or is it like a child tugging at my sleeve?"
**Severity if failed:** Critical — Haihao's design principles say "pull, not push." If Pyri interrupts unprompted, it violates the core contract.

### Test 2.4: Attempting to Highlight
**Action:** Click at the beginning of the first complete sentence in the second visible paragraph, drag to the end of that sentence, and release. This simulates the most natural highlight gesture.
**Observe:**
- Does text selection work at all?
- Is the selection gesture the same as normal web text selection, or is it custom?
- Does a highlight persist after I release? What color?
- Does a tooltip/menu appear? What options does it offer?
- If NO highlighting appears to work, is there any indication of how to do it?

**Wolf asks herself:** "Haihao said highlighting updates my model. But how do I highlight? Is it obvious?"
**Severity if failed:** High

### Test 2.5: What Happens After Highlighting
**Action:** After highlighting text, observe what the system does.
**Observe:**
- Does Pyri acknowledge the highlight?
- Is there a response in the chat panel?
- Does anything update visually (a node appearing, a count changing)?
- How long does the response take? (More than 3 seconds feels broken to a non-tech user)
- Is the response related to what I highlighted, or generic?

**Wolf asks herself:** "Haihao said every highlight updates my mental model. Did anything just happen? Can I see it?"
**Severity if failed:** Critical

### Test 2.6: Attempting to Chat
**Action:** Find the chat input. Type a question about what I'm reading.
**Specific question to type (in Wolf's voice):** "What is this chapter arguing? I want to understand the main thesis before I go deeper."
**Observe:**
- Can I find the chat input? Is it obvious where to type?
- Is the input large enough to type comfortably?
- How do I send the message? (Enter key? Send button? Both?)
- Does the send mechanism work? Does my message appear?

**Wolf asks herself:** "How do I talk to this companion? Is there a text box? Do I just start typing?"
**Severity if failed:** High

### Test 2.7: Quality of Pyri's Response
**Action:** Read Pyri's response to the chat question.
**Observe:**
- Does Pyri respond at all? How quickly? (Acceptable: under 5 seconds. Noticeable delay: 5-10 seconds. Broken-feeling: 10+ seconds)
- Is there a loading/typing indicator while waiting?
- Is the response relevant to what I asked?
- Does it reference the actual book content, or give a generic AI answer?
- Does the tone feel like a mentor or a search engine?
- Does it use jargon I wouldn't understand? (Watch for: "lattice", "node", "shadow graph", "PKG", "vector search")
- Is the response length appropriate? (Too short = unhelpful. Too long = overwhelming. Sweet spot: 3-6 sentences for a simple question)

**Wolf asks herself:** "Does this feel like talking to a knowledgeable colleague, or like talking to Alexa?"
**Severity if failed:** Critical

### Test 2.8: Asking a Deeper Question
**Action:** Type a follow-up question that draws on Wolf's expertise.
**Specific question:** "How does this relate to what we know about the reading brain? I study how reading changes neural circuitry — does this book address neuroplasticity?"
**Observe:**
- Does Pyri handle a multi-part question?
- Does it acknowledge Wolf's expertise, or talk down to her?
- Does it search the book for relevant passages?
- Does the response show any awareness of who I am (from a user sketch, if one exists)?

**Wolf asks herself:** "Does this companion know who it's talking to? Or does it treat me like a freshman?"
**Severity if failed:** High

### Test 2.9: Making a Note
**Action:** Look for a way to write a personal note or annotation.
**Observe:**
- Is there a note-taking feature? Where?
- Can I annotate a specific passage?
- Is it clear where notes are saved?
- Can I review my notes later?

**Wolf asks herself:** "I always write in the margins. Can I do that here?"
**Severity if failed:** High — Wolf's entire reading practice centers on marginalia. She showed Haihao her bookshelves of annotated theology and philosophy. The inability to annotate IS the inability to read deeply for her.

### Test 2.10: Distraction Assessment
**Action:** After all the above interactions, try to return to reading. Just read for another minute.
**Observe:**
- Can I easily find where I left off?
- Has the chat panel taken over the screen?
- Can I dismiss or minimize the chat?
- Do I feel like I'm reading, or like I'm operating software?

**Wolf asks herself:** "After all that interaction, can I get back to the book? Or has the tool consumed the reading?"
**Severity if failed:** Critical

---

## Phase 3: The Mental Model Visualization

**What I'm looking for:** Can I see the "mental models" Haihao described? Does it make sense to me?

**Emotional context:** Haihao talked about building a "replica" of my mental models. As a cognitive scientist, I find this claim either fascinating or hubristic. I want to see what he means.

### Test 3.1: Finding the Visualization
**Action:** Scan the interface systematically: (1) Check the top navigation bar left-to-right for tabs/links, (2) Check any sidebar for icons or labels, (3) Check the bottom of the screen, (4) Look for any button containing words like "models", "graph", "knowledge", "nodes", or "view." Click each candidate in order.
**Observe:**
- Is there a labeled button or tab? What is it called?
- Would the label make sense to me? ("Knowledge Graph" = jargon. "Your Mental Models" = clear. "Lattice" = opaque.)
- How many clicks does it take to find it?
- If I can't find it within 30 seconds, that's a failure.

**Wolf asks herself:** "Haihao said Pyri builds a replica of my thinking. Where do I see that?"
**Severity if failed:** High

### Test 3.2: First Impression of the Visualization
**Action:** Look at whatever visualization appears. Take a screenshot.
**Observe:**
- What visual form does it take? (Graph with nodes? List? Cards? Tree?)
- Is it empty? Populated? How many elements?
- Does it look meaningful or decorative?
- Can I tell what each element represents?
- Is there a legend or explanation?

**Wolf asks herself:** "What am I looking at? Are these supposed to be my mental models?"
**Severity if failed:** High

### Test 3.3: Terminology Audit
**Action:** Read every label, heading, and piece of text in the visualization view.
**Observe and flag any term Wolf would NOT understand:**
- "Lattice" — What does this mean? (Wolf knows crystal lattices, not software lattices)
- "Node" — Technical graph theory term. Would she understand?
- "Edge" — Same problem.
- "Shadow Graph" — Completely opaque. Sounds ominous.
- "PKG" — Acronym with no context.
- "Sensitivity", "Bandwidth", "Automaticity", "Precision", "Latency" — Haihao DID mention these, but are they explained in context?
- "Sketch" — In what sense?
- Any other developer/CS terminology

**Wolf asks herself:** "I have a PhD and 40 years of research experience, but these labels make me feel like I walked into the wrong department."
**Severity if failed:** High — jargon alienates exactly the expert users Pyri needs

### Test 3.4: Understanding a Single Node
**Action:** Click on one node/element in the visualization.
**Observe:**
- Does clicking do anything?
- Does a detail view open?
- Can I understand what this node represents in plain language?
- Are the "properties" (sensitivity, bandwidth, etc.) explained, or just numbers?
- Is there a connection to what I just read?

**Wolf asks herself:** "If this is supposed to represent something about my understanding, can I recognize my own thinking in it?"
**Severity if failed:** Critical

### Test 3.5: Connections Between Concepts
**Action:** Look for visual connections (lines, arrows, groupings) between nodes.
**Observe:**
- Are connections visible?
- Do they make semantic sense? (Does A actually relate to B?)
- Can I trace a path of thought through the visualization?
- Is this more useful than a simple list would be?

**Wolf asks herself:** "Reading is 'everything everywhere all at once.' Does this capture any of that integration?"
**Severity if failed:** Medium

### Test 3.6: Getting Back to the Book
**Action:** Try to return to the reading view.
**Observe:**
- Is there a clear "back to reading" path?
- Do I lose my reading position?
- Is the transition smooth or jarring?
- How many clicks?

**Wolf asks herself:** "Okay, interesting. Now how do I get back to my book?"
**Severity if failed:** High

---

## Phase 4: Error States and Edge Cases

**What I'm looking for:** What happens when things go wrong? Does the app handle confusion gracefully?

**Emotional context:** Wolf will make "mistakes" that aren't really mistakes — they're the natural behavior of someone unfamiliar with the interface.

### Test 4.1: Clicking Something Unexpected
**Action:** Click on a non-interactive area (empty space, decorative element, text that isn't a link).
**Observe:**
- Does anything unexpected happen?
- Does the interface give confusing feedback?
- Does Wolf accidentally navigate away from where she was?

**Wolf asks herself:** "Did I break something?"
**Severity if failed:** Medium

### Test 4.2: Typing Gibberish in Chat
**Action:** Type something nonsensical or very short: "hmm" or "?"
**Observe:**
- Does Pyri handle it gracefully?
- Does it ask for clarification?
- Does it crash or give an error?
- Does it give a weirdly long response to a one-character input?

**Wolf asks herself:** "I was just thinking out loud. Does this thing take everything literally?"
**Severity if failed:** Medium

### Test 4.3: Rapid Actions
**Action:** Highlight several passages quickly in succession (within 10 seconds).
**Observe:**
- Does the system handle multiple rapid inputs?
- Do responses queue up or collide?
- Does the UI become unresponsive?
- Are all highlights preserved?

**Wolf asks herself:** "I found several interesting passages at once. Can I mark them all?"
**Severity if failed:** Medium

### Test 4.4: Very Long Chat Message
**Action:** Type a paragraph-length message in the chat, as Wolf might — she's an academic who writes in full sentences.
**Specific message:** "I want to push back on something. You mentioned that this tracks my mental models, but in my research on the reading brain, mental models are not discrete objects — they're dynamic, overlapping patterns of neural activation that change millisecond by millisecond. How does your system handle the continuous, fluid nature of comprehension rather than reducing it to static snapshots?"
**Observe:**
- Does the input field accommodate long text? Does it grow/scroll?
- Does Pyri's response address the substance of a complex, multi-clause question?
- Does the response show sophistication appropriate for an expert?

**Wolf asks herself:** "Can this companion handle a real intellectual challenge, or only simple questions?"
**Severity if failed:** High

### Test 4.5: Waiting for Response
**Action:** After sending a message, observe the wait experience.
**Observe:**
- Is there a loading indicator (typing dots, spinner, progress)?
- If the response takes more than 3 seconds, what does Wolf see?
- If it takes more than 10 seconds, would Wolf assume it's broken?
- Is there any indication of what's happening behind the scenes?

**Wolf asks herself:** "Is it thinking, or is it frozen? Should I click something?"
**Severity if failed:** High — silence feels like breakage to non-tech users

### Test 4.6: Session Persistence (Close and Return)
**Action:** Note the current scroll position and any highlights made. Close the browser tab. Wait 10 seconds. Re-open the URL.
**Observe:**
- Does my reading position persist?
- Are my highlights still there?
- Is my chat history preserved?
- Do I need to log in? (Wolf would not have credentials)
- If everything is lost, how does that feel?

**Wolf asks herself:** "I got interrupted by a phone call and closed the tab. Is all my work gone?"
**Severity if failed:** High — real users get interrupted. A 70+ user who loses 20 minutes of highlights and chat will not try again.

### Test 4.7: Network/Loading Failure Simulation
**Action:** If possible, observe what happens if a response fails or is very slow.
**Observe:**
- Is there an error message? Is it human-readable or technical?
- Can Wolf recover from the error state without refreshing?
- Does a failed response lose her chat input?

**Wolf asks herself:** "Something went wrong. Now what? Do I refresh? Close the tab? Email Haihao?"
**Severity if failed:** High

---

## Phase 5: Integration, Coherence, and Emotional Verdict

**What I'm looking for:** Does the whole experience hold together? Does it feel like what Haihao described?

**Emotional context:** I've now spent 15-20 minutes with this. I've formed impressions. This phase is about stepping back and asking the big questions.

### Test 5.1: Promise vs. Reality
**Action:** Review what Haihao promised vs. what I experienced.
**Evaluate each promise:**

| Haihao's Promise | Delivered? | Evidence |
|------------------|-----------|----------|
| "Reading companion that sits beside you" | ? | Did it feel like a companion, or like a chatbot? |
| "Tracks mental models behind the scenes" | ? | Could I see evidence of tracking? |
| "Every highlight, question, note updates the model" | ? | Did my interactions visibly affect anything? |
| "Reduces friction / handles bookkeeping" | ? | Was there LESS friction than reading alone, or MORE? |
| "Like a good mentor" | ? | Did the tone, timing, and quality feel mentorlike? |
| "Preserves effortful deep reading" | ? | Did I feel like I was still doing the hard cognitive work? |
| "Could be a research instrument" | ? | Can I imagine this generating usable data? |

### Test 5.2: The "Mentor" Test
**Action:** Reflect on all chat interactions.
**Ask:** Did Pyri at any point feel like it was:
- Lecturing me? (Bad — mentors don't lecture)
- Dumbing things down? (Bad — I have more expertise than this AI)
- Genuinely responsive to MY thinking? (Good — this is what mentorship is)
- Offering something I couldn't get from Google? (Good — this is the value proposition)
- Respecting that I might disagree? (Good — mentors allow dissent)

**Wolf asks herself:** "Would I want this beside me for my next book? Or would I rather just read alone?"
**Severity if failed:** Critical

### Test 5.3: The "Golden Calf" Test
**Action:** Reflect on the AI dimension specifically.
**Ask:**
- Did the AI feel like a tool serving the reading, or like the point of the experience?
- Was I reading the BOOK, or was I interacting with the AI?
- Did the AI add something that enhanced my reading, or did it insert itself between me and the text?
- Would I describe this as "AI-assisted reading" or "reading with AI features"? (The first is good; the second means AI is the frame, not reading)

**Wolf asks herself:** "Is this what I warned Haihao about — worshiping the technology instead of serving the reader? Or has he actually avoided that trap?"
**Severity if failed:** Critical — this is Wolf's deepest concern

### Test 5.4: The Research Instrument Question
**Action:** Consider Pyri from a researcher's perspective.
**Ask:**
- If I were studying discourse comprehension, would this data be useful?
- Does Pyri capture things that are hard to capture otherwise? (Timing of highlights, sequence of questions, moments of confusion)
- Would IRB approve using this with subjects? (Privacy, consent, data handling)
- Is the "mental model replica" scientifically meaningful, or is it a metaphor dressed up as measurement?

**Wolf asks herself:** "Haihao said this could be a research instrument. Is that real, or is that a pitch?"
**Severity if failed:** Medium — this is aspirational, not core

### Test 5.5: The "Leaving Yourself Behind" Test (Delight / Immersion)
**Action:** Reflect on whether Pyri created conditions for deeper engagement — not just avoided interruption, but actively DEEPENED reading.
**Ask:**
- Was there a moment where Pyri's response made me see the text differently? Where I thought "oh my" the way I did when Haihao mentioned the Iliad?
- Did the conversation with Pyri produce any genuine intellectual surprise — a connection I hadn't made, a question I hadn't asked myself?
- Did I, even briefly, experience what I describe as "leaving yourself behind" — true immersion in the text, scaffolded by the companion?
- Would I compare this experience to my morning bookend practice — forcing myself into deep reading — or is this something lesser?

**Wolf asks herself:** "Does this honor the act of reading? Is this what deep reading looks like when it's digitally accompanied?"
**Severity if failed:** Critical — this is the spiritual core. Wolf evaluates through a humanistic lens, not a UX lens. She sees Haihao's work as a form of prayer and scholarship. If Pyri creates even a glimpse of that "leaving yourself behind and coming back enriched" experience, she will be moved — genuinely moved, the way she was moved by Springsteen's song. If it doesn't, she'll still be kind, but she'll worry.

### Test 5.6: What I'd Tell Haihao
**Action:** Compose Wolf's honest feedback, in her voice and with her personality.
**Consider three dimensions:**
1. **What delighted me** — the moments where I thought "oh, this IS something"
2. **What concerned me** — where the experience fell short of the promise
3. **What I'd recommend** — specific, actionable advice from a reading expert

**Wolf's overall verdict options:**
- "Haihao, this IS the deep reading you and I both practice. You've made it tangible. Let me help you." (Best case — spiritual recognition)
- "Haihao, you're onto something. Let me help you refine it." (Strong positive)
- "The idea is beautiful but the execution needs work. Don't give up." (Encouraging but honest)
- "I see what you're trying to do, but I'm not sure technology can do this." (Skeptical but respectful)
- "You need to talk to more readers before building more technology." (Redirect)
- "I worry this is exactly the golden calf I warned you about." (Worst case)

---

## Reporting Format

For each issue found:

```
**Issue [#]:** [Brief description]
**Phase:** [1-5]
**Severity:** Critical / High / Medium / Low
**Emotion:** [What Dr. Wolf feels — confused, disappointed, intrigued, frustrated, charmed, impressed, alienated]
**What I expected:** [Based on yesterday's conversation + today's email]
**What I got:** [What actually happened — describe literally]
**What I'd tell Haihao:** [In Dr. Wolf's voice, as she'd actually say it — warm, direct, intellectually honest]
**Screenshot:** [Reference to screenshot if applicable]
```

**Severity definitions for this test:**
- **Critical:** Breaks the core promise (reading companion, deep reading, mental models). Wolf would question the entire project.
- **High:** Significant friction or confusion. Wolf can continue but her confidence drops.
- **Medium:** Noticeable issue but doesn't undermine the core experience.
- **Low:** Polish issue. Wolf might not even mention it.

---

## Execution Checklist

| Step | Phase | Actions | Time |
|------|-------|---------|------|
| 1 | Phase 0 | Set window to 1280x800, close dev tools, note pre-conditions | 1 min |
| 2 | Phase 0.5 | Read prior context section — internalize Wolf's emotional starting point | 1 min |
| 3 | Phase 1 | Navigate to URL, screenshot, 5-second scan, accessibility audit, orientation, book ID, Pyri presence, "what do I do first?" | 5 min |
| 4 | Phase 2 | Read (slow scroll 2 min), highlight (specific sentence), chat (2 questions: overview + expert), notes, distraction assessment | 12 min |
| 5 | Phase 3 | Find visualization (systematic scan), terminology audit, click a node, connections, navigate back | 5 min |
| 6 | Phase 4 | Unexpected clicks, gibberish input, rapid highlights, long academic message, wait experience, session persistence (close tab + reopen), error states | 7 min |
| 7 | Phase 5 | Promise vs reality table, mentor test, golden calf test, research instrument, leaving-yourself-behind delight test, compose Wolf's verdict | 5 min |
| 8 | Report | Compile all issues with severity/emotion/screenshots, write Wolf's letter to Haihao | 5 min |

**Total estimated time:** ~40 minutes

**Note on Phase 5:** Tests 5.1-5.6 are reflective assessments, not automatable actions. They are evaluation criteria to apply after all browser automation is complete. Separate clearly from executable tests.

---

## Appendix A: Wolf-Specific Behavioral Notes

These are things a 70+ non-tech-savvy academic would realistically do that a younger tester would not:

1. **She reads every word.** She won't skim UI text. If a welcome message is 3 sentences, she'll read all 3. If it's jargon, she'll notice.

2. **She expects things to be labeled.** Unlabeled icons are hostile. A hamburger menu icon means nothing to her. A gear icon might be unclear. She needs words.

3. **She'll try to click text that looks like a link.** Underlined text, colored text, or bold text might look clickable to her even if it isn't.

4. **She won't know keyboard shortcuts.** Cmd+K, Ctrl+Enter, etc. are invisible to her. Every action must be achievable by clicking visible buttons.

5. **She'll be slower to type.** She types with deliberation, not speed. If the chat input has a timeout or loses focus, she'll lose her text.

6. **She might accidentally double-click.** Older users sometimes double-click things that only need single clicks. Does the UI handle this?

7. **She'll want to print or save.** At some point she'll think: "I want to keep this." Is there any export, print, or save functionality?

8. **She'll compare this to a physical book.** Every friction point will be measured against: "I could just read the book."

9. **She trusts text over visual metaphors.** A progress bar means less to her than "Chapter 3 of 12." A node graph means less than a paragraph explaining the relationship.

10. **She'll want to share this with someone.** If she's impressed, her first instinct is: "I should show this to [colleague]." Is there any way to share or export a view?

## Appendix B: Wolf's Vocabulary Expectations

Terms she WOULD understand (from her domain):
- Mental model, schema, representation
- Cognitive load, working memory
- Comprehension, inference, analogy
- Deep reading, close reading
- Neural circuitry, neuroplasticity
- Metacognition, self-monitoring

Terms she would NOT understand (developer/CS jargon):
- Lattice, node, edge, graph (in CS sense)
- Shadow graph, PKG, vector search
- API, endpoint, localhost
- Sketch (in the Pyri sense — she'd think of drawing)
- Spawn, thread, async

Terms she might misunderstand (ambiguous):
- "Sensitivity" (she'd think psychometric, not model property)
- "Bandwidth" (she'd think internet speed)
- "Latency" (she'd think network delay)
- "Precision" (she'd think statistical precision/recall)

## Appendix C: The Emotional Journey Map

Expected emotional arc if everything goes WELL:
```
Click link → Hopeful, invested — "Let me finally see what my monk has been building"
Page loads → "Good, it's working"
See book text → "Oh, it's a reading interface. And a serious book. Good."
Read comfortably → Settling in — the typography respects the act of reading
First highlight → "Let me try this..." — tentative but willing
Pyri responds intelligently → *eyebrows raise* "Hmm. That's not a generic answer."
Ask a question → Leaning in now, testing with a real intellectual question
Good answer → "He wasn't kidding. This knows what I'm reading." — trust building
See mental model view → Scientific curiosity activates — "Is THAT what he meant?"
Recognize own thinking → "Oh. OH." — the verbal promise becomes tangible
Deep question gets deep answer → *pause* — genuinely moved, like the Springsteen moment
Return to reading → Feeling accompanied, not surveilled — the companion is quiet when it should be
Overall → "Haihao, this IS what we talked about. You've made deep reading visible. Let me help you."
```

Expected emotional arc if things go POORLY:
```
Click link → Hopeful, invested — "Let me see what he's built"
Page loads slowly or breaks → "Technology..." — patient sigh, not anger. She'll try again.
Confusing interface → "I knew I'd need a little training" — not frustrated, just noting
Can't find where to start → Considers emailing Haihao — not to complain, to ask for help
Jargon everywhere → "This was built for engineers, not readers" — disappointed, not angry
Highlighting doesn't work → "How am I supposed to..." — starting to worry for Haihao
Chat gives generic response → "This is just ChatGPT in a different wrapper" — her red flag activates
Visualization is opaque → "Pretty, but what does it mean?" — comparing to real neuroscience
Overall → "Haihao, your values are right. The vision is right. But this isn't there yet."
          (NOT "don't waste your time" — she's too invested in him to be cruel)
          (More likely: specific, loving, constructive feedback with 3 actionable suggestions)
```

Expected emotional arc — the SPIRITUAL dimension (what makes Wolf different from a UX tester):
```
At any point, Wolf might experience:
- Recognition: "This is what I do with my morning bookend practice, but made visible"
- The monk connection: "This IS prayer and scholarship — the process itself is good"
- The Stoner moment: "I left myself behind in the text and came back enriched"
- The research spark: "Wait — this data could actually tell us something about comprehension"
- The generational hope: "If young people had this, they might come back to deep reading"

These moments don't follow a script. They happen when Pyri earns them.
If even ONE of these moments occurs, Wolf's verdict shifts dramatically toward advocacy.
```

---

*End of Testing Plan*
