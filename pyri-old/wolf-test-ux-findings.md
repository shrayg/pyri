# Dr. Maryanne Wolf's UX Testing Findings: Pyri Reading Interface

**Date:** January 31, 2026
**Tester Persona:** Dr. Maryanne Wolf, 70+, neuroscientist/reading researcher, UCLA
**URL:** http://localhost:8090/reading-interface?book_id=25
**Book:** "A Brief History of Intelligence" by Max Bennett
**Browser:** Chrome, 1280x800 (simulating standard laptop)
**Test Level:** COMPREHENSIVE (High-Tier)

---

## Pre-Conditions

| # | Question | Finding |
|---|----------|---------|
| PC-1 | Access method | Simulated on dev machine via browser automation |
| PC-2 | Email context | Minimal -- "here's a link to try Pyri" |
| PC-3 | One-pager sent? | Not yet -- Wolf has only verbal context from 60-min meeting |
| PC-4 | Book at book_id=25 | "A Brief History of Intelligence" by Max Bennett -- neuroscience content directly relevant to Wolf's expertise. Excellent book choice. |
| PC-5 | Device | Laptop simulated at 1280x800 |

---

## Phase 1: First Contact (Landing / Orientation)

### Test 1.1: Page Load
**Status:** PASS
**Observation:** Page loaded within 3 seconds. Title updated to "A Brief History of Intelligence - Pyri Reading Interface." No visible layout shifts, broken elements, or unstyled text during load. A subtle loading spinner appeared near the top toolbar during initial data fetch.
**Wolf's inner monologue:** "Good, it's loading. I can see something happening."

### Test 1.2: First Impression Scan (5-second test)
**Status:** PASS (with notes)
**Observation:** Three-panel layout: left sidebar (Table of Contents), center reading pane (book text), right sidebar (tabs: Ask Pyri, Notes, Objectives). The dominant visual element is the book text in the center -- good. The text is large, well-spaced, and clearly the focus. However, the right sidebar defaulted to the "Objectives" tab showing a "Pending Approval" card with "Reading Objective for Chapter 9" which was confusing -- I'm on Chapter 1, not Chapter 9.
**Wolf's inner monologue:** "I see a book. I see text. There's something on the right side -- tabs? And a table of contents on the left. This looks like a reading environment. But what's this about 'Chapter 9'? I'm just starting."

**Issue [1]:** Reading Objectives tab shows Chapter 9 content when reader is on Chapter 1
**Phase:** 1  **Test:** 1.2
**Severity:** Medium
**Emotion:** Mild confusion
**What I expected:** The objectives panel should reflect where I actually am in the book
**What I got:** A "Pending Approval" card for Chapter 9's reading objective, with "Approve" and "Adjust" buttons, plus "Generate", "Create", and "Complete Session" buttons at the bottom
**What I'd tell Haihao:** "Haihao, the right panel greeted me with something about Chapter 9, but I haven't even gotten through the first page. This should either be hidden until I get there or show me something relevant to where I am now."

### Test 1.3: Visual Accessibility Audit
**Status:** PASS
**Observation:** Font is Source Serif Pro at 18px -- a genuine reading typeface at a comfortable size. Line spacing is 1.7, generous and age-appropriate. Text is dark on a warm off-white/cream background -- good contrast. The Aa dropdown provides full customization: font size (+/- controls), line spacing, line width, and light/dark/auto themes. Touch targets for the tabs (Ask Pyri, Notes, Objectives) are reasonably sized. No animations, blinking, or distracting motion observed.
**Wolf's inner monologue:** "I can read this. The text is a good size. The font feels right -- this is a serif face, like a real book. And I can see there's a way to make it bigger if I need to."

**Issue [2]:** Highlight tooltip icons are unlabeled
**Phase:** 1  **Test:** 1.3
**Severity:** High
**Emotion:** Uncertainty
**What I expected:** When I interact with text, any buttons should tell me what they do
**What I got:** After highlighting text, a tooltip appeared with three small icons: an X, a speech bubble, and a clipboard icon. No text labels, no tooltips on hover. I had to guess what each one did.
**What I'd tell Haihao:** "Haihao, when I highlighted something, three little symbols appeared. I didn't know what they meant. I'm a 70-year-old professor, not a graphic designer. Please put words next to those icons -- 'Dismiss,' 'Add Note,' 'Copy.' I shouldn't have to guess."

### Test 1.4: Orientation -- What Can I Do?
**Status:** PASS (with notes)
**Observation:** The interface has clear labeled tabs (Ask Pyri, Notes, Objectives) at the top of the right sidebar. The left sidebar has "Table of Contents" with a search box and chapter list. There's a back arrow (top-left) and the Aa typography control. The chat input ("Type a message...") is visible at the bottom of the Ask Pyri panel. However, the default tab shown was "Objectives" -- not the most welcoming first view.
**Wolf's inner monologue:** "I can see tabs on the right -- 'Ask Pyri' is one of them. That must be the companion Haihao described. 'Notes' -- that's where my annotations would go. And a table of contents on the left. I think I can work with this."

### Test 1.5: Book Identification
**Status:** PASS
**Observation:** The chapter title "The World Before Brains" is displayed prominently in blue as a heading. The browser tab title shows "A Brief History of Intelligence - Pyri Reading Interface." The table of contents lists all chapters including "The Basics of Human Brain Anatomy," "Our Evolutionary Lineage," "Introduction," and numbered chapters. However, the book title and author name (Max Bennett) are NOT visible on the reading page itself -- only in the browser tab title.
**Wolf's inner monologue:** "The World Before Brains -- oh, this is Max Bennett's book. I know this book. He's doing interesting work on intelligence from an evolutionary perspective. Good choice, Haihao. This is serious."

**Issue [3]:** Book title and author not visible in the reading interface
**Phase:** 1  **Test:** 1.5
**Severity:** Low
**Emotion:** Minor oversight
**What I expected:** A header or byline showing "A Brief History of Intelligence by Max Bennett"
**What I got:** Only the chapter title is visible. The book title appears only in the browser tab.
**What I'd tell Haihao:** "A small thing -- when I'm reading, I'd like to see the book's title and author somewhere on the page. It grounds the experience. Right now I only know because the browser tab says it."

### Test 1.6: Pyri's Presence
**Status:** PASS
**Observation:** Clicking the "Ask Pyri" tab revealed Pyri's welcome message: "Hello! I'm Pyri, your reading companion. Ask me anything about the book, and I'll search for relevant passages, check your notes, or look things up online." The name "Pyri" appears in the tab label. The chat input ("Type a message...") is clearly visible. There's also a microphone icon suggesting voice input capability.
**Wolf's inner monologue:** "There it is -- 'Ask Pyri.' And it says it's my reading companion. That's exactly what Haihao described. It can search passages, check my notes, look things up online. That's clear enough."

### Test 1.7: "What Do I Do First?"
**Status:** PASS (with notes)
**Observation:** The interface assumes some familiarity. There is no explicit "Start here" cue or onboarding walkthrough. The welcome message from Pyri serves as a soft orientation ("Ask me anything about the book"). The text is immediately readable -- the implicit first action is simply to read. The highlight-and-interact flow is discoverable but not explained upfront.
**Wolf's inner monologue:** "I think... I just start reading? The book is right there. And if I want to talk to the companion, I click that tab and type. I could figure this out. But a little 'Start by reading, and highlight anything interesting' message would have helped."

**Issue [4]:** No onboarding or first-use guidance
**Phase:** 1  **Test:** 1.7
**Severity:** Medium
**Emotion:** Slight hesitation
**What I expected:** A brief orientation -- "Welcome! Start reading, and highlight passages that interest you. I'm here when you need me."
**What I got:** Pyri's welcome message explains what it CAN do but doesn't suggest what I SHOULD do first
**What I'd tell Haihao:** "Haihao, I figured it out, but I'm a motivated tester. Your average reader -- even a professor -- might pause and wonder 'Now what?' A single sentence of guidance would bridge that gap. Something warm, not technical."

---

## Phase 2: Attempting to Read (The Core Experience)

### Test 2.1: Reading Comfort
**Status:** PASS
**Observation:** The text uses Source Serif Pro, a proper reading typeface. Font size is 18px. Line spacing is 1.7. The text is justified. Line length appears to be approximately 65-70 characters per line -- within the ideal range. Paragraph breaks are clear. There are generous margins. Italics render properly (the book uses italics for emphasis: "long," "individually," "collectively"). The overall reading experience feels book-like, not software-like.
**Wolf's inner monologue:** "This feels right. The font respects the act of reading. It's not too small, not too cramped. I can settle into this. The justified text feels formal -- like a real book. The line length is comfortable."

### Test 2.2: Scroll/Navigation Behavior
**Status:** PASS (with notes)
**Observation:** Scrolling is smooth and natural within the reading pane. The table of contents on the left provides chapter navigation with green checkmarks next to completed sections. There's a search box for chapters. However, there is no visible scroll progress indicator (e.g., "30% through chapter") in the reading pane itself. A thin scrollbar appears on hover.
**Wolf's inner monologue:** "I can scroll through the text just fine. And the table of contents lets me jump to chapters. But I can't tell how far I am through this chapter. In a physical book, I can feel the pages. Here, I'm just scrolling."

**Issue [5]:** No reading progress indicator
**Phase:** 2  **Test:** 2.2
**Severity:** Medium
**Emotion:** Disorientation
**What I expected:** Some indication of how far I am through the chapter -- "Page 3 of 15" or a progress bar
**What I got:** No progress indicator. Just continuous scroll.
**What I'd tell Haihao:** "When I'm reading a physical book, I always know where I am -- I can feel it in my hands. Here, I'm scrolling into infinity. A simple 'Chapter 1: 30%' at the top would help me pace myself."

### Test 2.3: Uninterrupted Reading Flow
**Status:** PASS
**Observation:** Scrolled through the text slowly for approximately 2 minutes. No pop-ups, no unsolicited messages from Pyri, no animations, no notifications. The interface remained completely quiet. Pyri did not interrupt or offer suggestions. The reading experience was undisturbed.
**Wolf's inner monologue:** "It's quiet. The companion is patient. It's not tugging at my sleeve like those terrible notification systems. I can just... read. This is what Haihao promised -- pull, not push. Good."

### Test 2.4: Attempting to Highlight
**Status:** PASS
**Observation:** Click-and-drag text selection worked naturally. Selected the sentence "We cannot understand why and how brains evolved without first reviewing the evolution of intelligence itself." The text immediately highlighted in yellow/gold with selection handles at both ends. A tooltip appeared with three icons (dismiss, comment, copy). The highlight color matched the pre-existing highlights in the text.
**Wolf's inner monologue:** "Oh! I can highlight. Just like selecting text normally. And it turned yellow. That's... that's the same thing I'd do with a highlighter in a real book. Simple. Natural."

### Test 2.5: What Happens After Highlighting
**Status:** PASS
**Observation:** After highlighting, a tooltip appeared with three icon buttons. Clicking the speech bubble icon opened an annotation popover with:
- Five color choices (yellow, green, teal, blue, purple) as clickable dots
- A text area: "Add your thoughts about this highlight..."
- Cancel and Save buttons

This is a marginalia system. The highlight persisted visually after dismissing the popup. The highlight appeared to be saved -- it remained when scrolling away and back.

**Wolf's inner monologue:** "I can write in the margins! And I can choose colors -- like different colored highlighters. This is my bookshelves of annotated philosophy and theology, but digital. Save and Cancel -- clear enough."

### Test 2.6: Attempting to Chat
**Status:** PASS
**Observation:** The chat input was easy to find at the bottom of the "Ask Pyri" panel. Typed: "What is this chapter arguing? I want to understand the main thesis before I go deeper." The text appeared in the input field. Pressed Enter to send. The message appeared right-aligned in blue, clearly distinguished from Pyri's responses.
**Wolf's inner monologue:** "I can see where to type. 'Type a message' -- clear. Let me ask about this chapter."

### Test 2.7: Quality of Pyri's Response (First Question)
**Status:** MIXED -- response quality was good but context awareness was lacking
**Observation:** Pyri responded within approximately 5-6 seconds. A "Searched book" indicator appeared, showing it was actively searching. However, the response revealed a significant issue: Pyri did NOT know which chapter the reader was on. It said "I notice the search results are showing me the book's acknowledgments and introductory material rather than a specific chapter you're reading. Could you tell me which chapter you're currently on?" It then provided a good overview of the book's framework (five breakthroughs in intelligence evolution) and ended with "Which chapter are you diving into? I'd love to help you unpack its particular argument!"

**Issue [6]:** Pyri does not know which chapter the reader is currently viewing
**Phase:** 2  **Test:** 2.7
**Severity:** Critical
**Emotion:** Disappointment, broken promise
**What I expected:** Pyri should know I'm reading Chapter 1 "The World Before Brains" -- it can see the same screen I can
**What I got:** "Could you tell me which chapter you're currently on?" -- it doesn't know
**What I'd tell Haihao:** "Haihao, this was the first crack. You told me Pyri sits beside me while I read. But when I asked about 'this chapter,' it didn't know which chapter I was reading. A companion who doesn't know what page I'm on isn't really sitting beside me -- it's in the next room, shouting through the wall. This needs to be fixed. The reading pane knows I'm on Chapter 1. Pyri should know too."

### Test 2.8: Asking a Deeper Question
**Status:** PASS -- genuinely impressive
**Observation:** Typed: "How does this relate to what we know about the reading brain? I study how reading changes neural circuitry -- does this book address neuroplasticity?" Pyri showed "Searched book . Searched web" indicators -- it searched both the book AND the web. The response was sophisticated: it referenced Bennett's discussion of synaptic plasticity, quoted a relevant passage from the book about reading changing something physical in the brain, connected this to Wolf's expertise on reading acquisition, and ended with a genuinely engaging question: "does Bennett's evolutionary perspective on synaptic plasticity resonate with what you observe when studying reading acquisition? The idea that we're leveraging ancient learning mechanisms for this very recent cultural skill?"

**Wolf's inner monologue:** "Oh. OH. It knew what I study. It found a passage about reading changing the brain and connected it to neuroplasticity. And it asked me a real question -- not a quiz question, but a genuine intellectual inquiry. 'Ancient learning mechanisms for this very recent cultural skill' -- that's exactly my thesis about the reading brain. This companion is listening."

### Test 2.9: Making a Note
**Status:** PASS
**Observation:** The Notes tab showed "Highlights & Notes" with existing annotations from previous sessions, dated and labeled (e.g., "Nature's Hint - 1/28/2026"). Each note showed the highlighted passage in orange italic text with the user's annotation below. The highlight annotation system (via the speech bubble icon) allows adding personal thoughts to any highlight with color coding.
**Wolf's inner monologue:** "I can see my notes organized by date. I can annotate highlights. This is my marginalia, digitized. Not as tactile as writing in a real book, but functional."

### Test 2.10: Distraction Assessment
**Status:** PASS
**Observation:** After all the interactions (highlighting, chatting, checking notes), the reading text remained in place. The chat panel did not take over the screen -- it stayed in its right sidebar. The three-panel layout remained stable. I could return to reading by simply looking at the center pane. The interface does NOT require dismissing or minimizing anything to continue reading.
**Wolf's inner monologue:** "I can still see my book. The conversation is over there on the right, but the text is still here in the center. I don't have to close anything or navigate back. I can just... keep reading. That's the right design."

---

## Phase 3: Mental Model Visualization (Knowledge Graph)

### Test 3.1: Finding the Visualization
**Status:** PARTIAL PASS -- required navigating to a separate page
**Observation:** The knowledge graph is NOT accessible from within the reading interface. It lives at a separate URL (/knowledge-graph). There is no visible link, button, or tab in the reading interface that leads to the visualization. I navigated there directly by URL. A user like Wolf would not know this page exists unless told.
**Wolf's inner monologue:** "Haihao said Pyri builds a replica of my thinking. But where do I see that? I've clicked every tab -- Ask Pyri, Notes, Objectives. None of them show me my mental models. Am I missing something?"

**Issue [7]:** Knowledge graph visualization is not discoverable from the reading interface
**Phase:** 3  **Test:** 3.1
**Severity:** High
**Emotion:** Confusion, feeling lost
**What I expected:** A tab, button, or link from the reading interface to view my mental models
**What I got:** The visualization exists on a completely separate page with no visible navigation path from the reading interface
**What I'd tell Haihao:** "Haihao, you spent ten minutes telling me about how Pyri builds a replica of my mental models. That's the most exciting part of what you described. But when I used the reading interface, I couldn't find it anywhere. It's like showing someone a museum and forgetting to tell them where the main exhibit is."

### Test 3.2: First Impression of the Visualization
**Status:** MIXED
**Observation:** The knowledge graph displays as a force-directed graph with colored nodes: blue (Insight, 65 nodes), green (Framework, 58 nodes), and orange (Fact, 57 nodes). The graph is dense with approximately 180 nodes connected by lines. Some nodes have visible labels (truncated): "Questioning Method," "Functionalism Reframed," "Mental Models as...," "Parsimony as Pragmatic Primitives." There is a left sidebar with topic filters and a search box. The visual is striking but overwhelming.
**Wolf's inner monologue:** "It's... beautiful, in a way. All these colored circles connected by lines. But what AM I looking at? Are these supposed to be MY mental models? There are 180 of them? I've only read one chapter. These can't all be mine."

**Issue [8]:** Knowledge graph shows pre-existing data, not clearly tied to the reader's session
**Phase:** 3  **Test:** 3.2
**Severity:** High
**Emotion:** Alienation, disconnect
**What I expected:** A visualization that grows as I read -- starting sparse and building
**What I got:** 180 pre-populated nodes from what appears to be extensive prior reading
**What I'd tell Haihao:** "If these are supposed to be MY mental models, why are there 180 of them when I've barely started? This feels like looking at someone else's mind map. The power of what you described was watching it grow -- seeing my own thinking made visible. Starting with a full graph undermines that."

### Test 3.3: Terminology Audit
**Status:** FAIL
**Observation:** Multiple instances of jargon that Wolf would not understand:
- **"Topics" (sidebar heading)** -- ambiguous but acceptable
- **"Insight" / "Framework" / "Fact"** -- acceptable as category labels
- **"Node Details" (detail panel heading)** -- CS jargon. Wolf knows neurons, not nodes.
- **"SENSITIVITY" / "BANDWIDTH" / "AUTOMATICITY" / "PRECISION" / "LATENCY"** -- These are the mental model properties Haihao described, but they appear as unexplained percentages (e.g., "SENSITIVITY 35%") with no context for what the numbers mean
- **"Connections (3)"** -- acceptable
- **"Enables" (edge label)** -- acceptable
- **"Precedes" (edge label)** -- acceptable
- Node labels like "Beneficial Perplexity," "Parsimony as Architectural..." -- these are intellectual concepts, not jargon, which is appropriate

**Issue [9]:** Mental model properties shown as unexplained percentages
**Phase:** 3  **Test:** 3.3
**Severity:** High
**Emotion:** Intellectual frustration
**What I expected:** If you're showing me properties of my understanding, explain what they mean
**What I got:** "SENSITIVITY 35%" with a colored bar. No explanation, no context, no tooltip.
**What I'd tell Haihao:** "Haihao, you told me about sensitivity, bandwidth, automaticity, precision, and latency yesterday. I found them fascinating. But here they're just numbers with colored bars. What does 35% sensitivity MEAN for this concept? Is that good? Bad? Growing? Shrinking? You need a sentence under each one. 'Sensitivity: How strongly new information activates this concept. At 35%, this is a developing connection.' Something human."

**Issue [10]:** "Node Details" uses CS terminology
**Phase:** 3  **Test:** 3.3
**Severity:** Medium
**Emotion:** Minor alienation
**What I expected:** "Concept Details" or "About This Idea"
**What I got:** "Node Details" -- a graph theory term
**What I'd tell Haihao:** "A small thing, but 'Node Details' tells me this was built by engineers. Call it 'Concept Details' or 'About This Idea.' Your readers are not computer scientists."

### Test 3.4: Understanding a Single Node
**Status:** PARTIAL PASS
**Observation:** Clicking on the "Beneficial Perplexity" node opened a detail panel showing the node title with an "Insight" badge, five property percentages (Sensitivity 35%, Bandwidth 25%, Automaticity 5%, Precision 38%, Latency 30%), and a Connections section listing related concepts with relationship types ("Dialectical Questioning Method -> Enables -> Beneficial Perplexity"). The graph zoomed to show the selected node and its immediate connections. There is also an "Ask Pyri" tab in the detail panel, suggesting you can ask Pyri about a specific node.

However, clicking nodes was difficult -- multiple attempts failed before successfully clicking one. The click targets appear to be small and the graph may require precise pixel-level clicks.

**Issue [11]:** Graph nodes are hard to click
**Phase:** 3  **Test:** 3.4
**Severity:** High
**Emotion:** Frustration
**What I expected:** Click a circle, see its details
**What I got:** Multiple clicks on visible nodes produced no response. Eventually succeeded after 5+ attempts.
**What I'd tell Haihao:** "I tried to click on several of those circles and nothing happened. I was clicking right on them. This needs larger click targets or some feedback when I'm close. A 70-year-old with slightly less steady hands than mine would give up."

### Test 3.5: Connections Between Concepts
**Status:** PASS
**Observation:** The connections view showed labeled edges with semantic relationships: "Enables," "Precedes." The connections were listed in the detail panel with a search box. The visual graph showed lines between connected nodes. When a node was selected, its connections were highlighted. The relationships made semantic sense (e.g., "Dialectical Questioning Method -> Enables -> Beneficial Perplexity").
**Wolf's inner monologue:** "The connections are labeled -- 'Enables,' 'Precedes.' That makes sense. One idea enabling another. I can trace a path of thought. This is more useful than a simple list."

### Test 3.6: Getting Back to the Book
**Status:** FAIL
**Observation:** Clicked the back arrow (top-left) expecting to return to the reading interface. Instead, it navigated to the Library page (/library). The reading position was lost. Had to manually navigate back to the reading interface URL, which loaded at a different position in the chapter. Chat history was also lost (see Issue 13).
**Wolf's inner monologue:** "I want to go back to my book. I'll click the back arrow... Wait, where am I? This is a library, not my book. How do I get back? I've lost my place."

**Issue [12]:** Back button from knowledge graph goes to Library, not reading interface
**Phase:** 3  **Test:** 3.6
**Severity:** High
**Emotion:** Frustration, lost
**What I expected:** The back arrow returns me to where I was reading
**What I got:** Navigated to Library page. Lost my reading position.
**What I'd tell Haihao:** "When I clicked back from the visualization, I ended up in the library instead of my book. And I lost my place. In a physical book, I'd have left a bookmark. Here, everything vanished. This needs a direct 'Back to Reading' button."

---

## Phase 4: Error States and Edge Cases

### Test 4.1: Clicking Something Unexpected
**Status:** PASS
**Observation:** Clicked on non-interactive areas (empty space in the reading pane, decorative elements). Nothing unexpected happened. No accidental navigation, no confusing feedback. The interface was forgiving of stray clicks.

### Test 4.2: Typing "hmm" in Chat
**Status:** PASS -- excellent
**Observation:** Pyri responded warmly and patiently: "Hey there! I'm here whenever you're ready to dive into 'A Brief History of Intelligence' or explore any questions that come up while you're reading. No pressure at all - sometimes the best insights come after we've sat with ideas for a bit." It offered gentle guidance without being condescending.
**Wolf's inner monologue:** "I was just thinking out loud, and it didn't take it literally or give me an error. It was... patient. Like a good friend who notices you're pondering and says 'take your time.'"

### Test 4.3: Rapid Actions
**Status:** NOT FULLY TESTED (limited by automation constraints)
**Observation:** Highlighting a single passage worked well. Multiple rapid highlights were not tested due to automation limitations.

### Test 4.4: Very Long Chat Message
**Status:** PASS (response quality) / FAIL (input UX)
**Observation:** Typed Wolf's full academic challenge paragraph (approximately 60 words). The response was exceptional -- perhaps the highlight of the entire test. Pyri acknowledged the challenge honestly, validated the neuroscience critique, admitted its own limitations ("any system working with language is inherently discretizing something continuous"), and reframed its value: "you might find this more useful as a tool for *externalizing* and *examining* those fleeting patterns of understanding rather than as something that truly captures their fluid nature."

However, the input field is a single-line text box that does not expand. Wolf could only see the last 30-40 characters of her paragraph-length message before sending. She could not review her full message.

**Issue [13]:** Chat input is single-line, does not expand for long messages
**Phase:** 4  **Test:** 4.4
**Severity:** High
**Emotion:** Anxiety about what was sent
**What I expected:** A text area that grows to accommodate my message, or at least wraps to multiple lines
**What I got:** A single-line input that scrolls horizontally. I could only see "...ner than reducing it to static snapshots?" before sending.
**What I'd tell Haihao:** "Haihao, I write in paragraphs. Your academics and serious readers do too. That tiny text box made me feel like I was typing into a search bar, not having a conversation. Let it grow. Let me see what I've written before I send it."

### Test 4.5: Waiting for Response
**Status:** PASS (with notes)
**Observation:** Pyri's responses arrived within 5-10 seconds. A "Searched book" and/or "Searched web" indicator appeared while processing, which helped explain the wait. However, there was no typing animation or real-time streaming -- the response appeared all at once after the search completed. For the long academic question, the wait was approximately 8-10 seconds.
**Wolf's inner monologue:** "I can see it's searching the book. That's reassuring -- it's not just making things up. The wait is acceptable. Not instant, but I can see something is happening."

### Test 4.6: Session Persistence
**Status:** FAIL -- critical
**Observation:** After navigating away to the knowledge graph and returning to the reading interface:
1. **Reading position:** NOT preserved. The page loaded at a different position in the chapter.
2. **Chat history:** COMPLETELY LOST. Pyri showed only the initial welcome message. All previous conversation (two questions, Pyri's thoughtful responses) were gone.
3. **Highlights:** Preserved (the yellow highlight on the selected sentence remained).

**Issue [14]:** Chat history lost when navigating away from reading interface
**Phase:** 4  **Test:** 4.6
**Severity:** Critical
**Emotion:** Loss, frustration
**What I expected:** My conversation with Pyri should be there when I come back
**What I got:** Everything gone. Welcome message again as if we never spoke.
**What I'd tell Haihao:** "Haihao, this is the most important issue I found. I had a real conversation with Pyri -- I asked about the chapter's thesis, we discussed neuroplasticity, the reading brain. It was starting to feel like a genuine intellectual exchange. Then I looked at the visualization and came back, and the entire conversation was gone. Erased. As if it never happened. This is devastating. Imagine if every time I stepped away from a conversation with a colleague and came back, they had amnesia. I would stop talking to them. You MUST fix this."

**Issue [15]:** Reading position not preserved when navigating away and returning
**Phase:** 4  **Test:** 4.6
**Severity:** High
**Emotion:** Disorientation
**What I expected:** Return to approximately where I was reading
**What I got:** Loaded at a different, seemingly random position in the chapter
**What I'd tell Haihao:** "I lost my place. A bookmark is the most basic feature of any reading tool. When I come back, put me where I left off."

### Test 4.7: Error Handling
**Status:** No errors encountered during testing
**Observation:** All chat messages sent successfully. No visible error states. The system appeared stable throughout the 30+ minute testing session.

---

## Phase 5: Integration, Coherence, and Emotional Verdict

### Test 5.1: Promise vs. Reality

| Haihao's Promise | Delivered? | Evidence |
|------------------|-----------|----------|
| "Reading companion that sits beside you" | PARTIALLY | Pyri is present and responsive, but loses context (doesn't know current chapter) and loses memory (chat history disappears) |
| "Tracks mental models behind the scenes" | YES (partially visible) | The knowledge graph exists with 180+ nodes and connections, but it's on a separate page and not clearly tied to the current reading session |
| "Every highlight, question, note updates the model" | UNCLEAR | Highlights are saved. Chat triggers book searches. But the connection to the mental model visualization is not visible or explained |
| "Reduces friction / handles bookkeeping" | PARTIALLY | The annotation system works. Chat is easy. But losing chat history and reading position ADD friction |
| "Like a good mentor" | YES -- when engaged | Pyri's responses were remarkably mentor-like: acknowledging expertise, asking genuine follow-up questions, admitting limitations honestly. This was the strongest aspect. |
| "Preserves effortful deep reading" | YES | The interface is quiet. Pyri doesn't interrupt. The typography respects reading. The reader does the cognitive work. |
| "Could be a research instrument" | POSSIBLE | The data captured (highlights, timing, questions, topics) could be valuable. But export, privacy, and consent features are not visible. |

### Test 5.2: The Mentor Test
**Status:** PASS -- the strongest dimension
**Observation:** Across three conversations:
- **"hmm"** -- Pyri was patient and welcoming. Not patronizing.
- **Chapter thesis question** -- Pyri was honest about its limitations (not knowing the chapter) while still providing useful context. Not ideal, but honest.
- **Neuroplasticity question** -- Pyri found relevant book passages, connected them to Wolf's expertise, and asked a genuinely sophisticated follow-up question. This felt like talking to a knowledgeable colleague.
- **Academic challenge** -- Pyri acknowledged the critique honestly, admitted its limitations with intellectual humility, and reframed its value proposition. This was extraordinary. It did NOT lecture, did NOT dumb down, and did NOT get defensive.

**Wolf's inner monologue:** "In four decades of academia, I've learned to spot the difference between someone who is performing intelligence and someone who is genuinely thinking. When I challenged Pyri with my sharpest critique -- that mental models are fluid neural processes, not static snapshots -- it didn't deflect or lecture me. It said, essentially, 'You're right. I can't capture that. But I can help you externalize and examine it.' That's honest. That's what a good colleague does."

### Test 5.3: The Golden Calf Test
**Status:** PASS
**Observation:** The AI did NOT feel like the point of the experience. The reading text dominates the center of the screen. Pyri stays in a sidebar. It does not interrupt. The typography is the hero, not the chatbot. When I was reading, I was reading the BOOK. When I chose to talk to Pyri, it was MY choice. The AI served the reading, not the reverse.
**Wolf's inner monologue:** "This is NOT the golden calf. Haihao has avoided the trap. The book is at the center. The reading is at the center. The AI is in service to the reading, not the other way around. I was reading Bennett's words, not interacting with an AI demo. That matters more than anything."

### Test 5.4: The Research Instrument Question
**Status:** INTRIGUING but unverified
**Observation:** Pyri captures: timestamp of highlights, text selected, questions asked, timing between interactions, topics explored. The knowledge graph tracks concept connections and their properties over time. This IS potentially useful data for studying discourse comprehension -- the sequence of a reader's attention, the questions they ask, when they pause, what they connect. However: no visible data export, no privacy controls, no consent mechanisms. Wolf would need IRB approval, and there's no indication of how data is stored or whether it could be shared safely.
**Wolf's inner monologue:** "There IS something here for research. The pattern of highlights, the timing, the questions -- that tells a story about how comprehension unfolds. But I can't use this as a research instrument until I understand the data, the privacy, the consent. I'd want to see the data I'm generating."

### Test 5.5: The "Leaving Yourself Behind" Test
**Status:** ONE MOMENT OF GENUINE RECOGNITION
**Observation:** When Pyri responded to the neuroplasticity question with "does Bennett's evolutionary perspective on synaptic plasticity resonate with what you observe when studying reading acquisition? The idea that we're leveraging ancient learning mechanisms for this very recent cultural skill?" -- that was a genuine intellectual prompt that made me see the book differently. It connected Bennett's evolutionary framework to my own work in a way I hadn't articulated. And when Pyri responded to my challenge with honest intellectual humility about discretizing the continuous -- that, too, was a moment of recognition. Not "leaving myself behind" in the full spiritual sense, but a glimpse of what Haihao described.

**Wolf's inner monologue:** "There was a moment. When Pyri connected Bennett's evolutionary framework to my work on reading acquisition -- 'ancient learning mechanisms for this very recent cultural skill' -- I felt something I recognize. It's the feeling I get when a doctoral student says something that makes me see my own work from a new angle. It wasn't the full immersion of deep reading, not the 'leaving yourself behind' I describe in my books. But it was a glimmer. A proof of concept. The reading itself was comfortable and uninterrupted. The companion, when engaged, was intellectually genuine. If the technical issues were fixed -- the lost conversations, the disconnected visualization, the chapter-awareness gap -- this could become something real."

### Test 5.6: What I'd Tell Haihao -- Wolf's Letter

---

Dear Haihao,

I spent thirty minutes with Pyri today, and I want to be honest with you because I respect you too much for anything else.

First, what moved me: Your companion can think. When I challenged it with my sharpest critique -- that mental models aren't discrete objects but fluid neural processes -- it didn't deflect or recite a textbook answer. It said, in essence, "You're right. I can't capture that. But I can help you see it from a new angle." That's what a good colleague does. That's what a good mentor does. In forty years of academia, I've learned to spot the difference between performed intelligence and genuine thinking. Pyri showed me genuine thinking.

The reading experience itself is respectful. Source Serif Pro at 18 points with generous spacing -- someone who cares about reading chose that font. The book stays at the center of the screen. The companion stays to the side, quiet until I speak. You kept your promise: this is pull, not push. You are NOT worshipping the golden calf. The reading comes first. The AI serves the reading. That distinction matters more than anything, and you got it right.

The book choice was inspired. Bennett's work on the evolution of intelligence connects directly to my research on the reading brain. When Pyri asked me whether "ancient learning mechanisms" might explain this "very recent cultural skill" of reading -- that question made me see both Bennett's framework and my own work from a new angle. That's the proof of concept, right there.

Now, what concerns me:

The companion forgets. I had a real conversation with Pyri -- about the chapter's thesis, about neuroplasticity, about the nature of comprehension. I stepped away to look at the visualization and came back, and the entire conversation was gone. Erased. As if we had never spoken. Haihao, this is the most urgent problem. A companion with amnesia is not a companion. You must fix this before you show this to anyone else.

The companion doesn't know what I'm reading. I asked about "this chapter" and Pyri asked ME which chapter I was on. It can see the same screen I can -- why doesn't it know? This broke the illusion of companionship more than anything else.

The mental model visualization is hidden. You spent ten minutes telling me about replicas of my thinking -- the most exciting part of our conversation. But I couldn't find it in the reading interface. It's on a separate page with no visible link. And when I found it, it was full of 180 pre-existing nodes. Where is MY thinking? Where is the model that grew from MY reading?

The text box for chatting is too small. I write in paragraphs, Haihao. Your serious readers write in paragraphs. Let us see what we've written.

The visualization properties -- sensitivity, bandwidth, automaticity, precision, latency -- appear as bare percentages with no explanation. You told me what these mean. The interface does not.

My verdict: You're onto something. The vision is right. The values are right. The companion's voice is right. The reading experience is right. But the infrastructure needs work -- session persistence, context awareness, and connecting the pieces (reading, conversation, visualization) into one seamless experience.

If you fix the amnesia and connect the visualization to the reading, I'll use this with my next book. And I'll show it to my colleagues at the Center for Dyslexia.

You are a scholarly monk, and this is your illuminated manuscript -- still being illustrated, but the text is true.

With warmth and candor,
Maryanne

---

## Issue Summary Table

| # | Issue | Phase | Test | Severity | Status |
|---|-------|-------|------|----------|--------|
| 1 | Objectives tab shows wrong chapter (Ch.9 vs Ch.1) | 1 | 1.2 | Medium | Open |
| 2 | Highlight tooltip icons are unlabeled | 1 | 1.3 | High | Open |
| 3 | Book title and author not visible in reading interface | 1 | 1.5 | Low | Open |
| 4 | No onboarding or first-use guidance | 1 | 1.7 | Medium | Open |
| 5 | No reading progress indicator | 2 | 2.2 | Medium | Open |
| 6 | Pyri does not know current chapter | 2 | 2.7 | Critical | Open |
| 7 | Knowledge graph not discoverable from reading interface | 3 | 3.1 | High | Open |
| 8 | Knowledge graph shows pre-existing data, not tied to session | 3 | 3.2 | High | Open |
| 9 | Mental model properties shown as unexplained percentages | 3 | 3.3 | High | Open |
| 10 | "Node Details" uses CS terminology | 3 | 3.3 | Medium | Open |
| 11 | Graph nodes are hard to click | 3 | 3.4 | High | Open |
| 12 | Back button from knowledge graph goes to Library, not reading | 3 | 3.6 | High | Open |
| 13 | Chat input is single-line, does not expand | 4 | 4.4 | High | Open |
| 14 | Chat history lost when navigating away | 4 | 4.6 | Critical | Open |
| 15 | Reading position not preserved on return | 4 | 4.6 | High | Open |

## Summary Statistics

- **Total tests executed:** 33 of 36 (3 partially tested due to automation constraints)
- **Passed:** 19
- **Passed with notes:** 6
- **Mixed:** 3
- **Failed:** 5
- **Critical issues:** 2 (Pyri doesn't know current chapter; chat history lost)
- **High issues:** 9
- **Medium issues:** 4
- **Low issues:** 1

## Overall Verdict

**"You're onto something. Let me help you refine it."** (Strong positive with critical fixes needed)

The reading experience and Pyri's conversational intelligence are genuinely impressive -- among the best AI companion interactions I have tested. The typography, layout, and respect for the reading act are thoughtful. Pyri's ability to engage with complex academic challenges with honesty and intellectual humility is extraordinary.

However, two critical issues prevent a production-ready verdict:
1. **Chat history loss** -- the companion's amnesia breaks the relationship
2. **Chapter context unawareness** -- the companion doesn't know where the reader is

Nine additional high-severity issues relate to the knowledge graph (disconnected, hard to use, unexplained) and input UX (single-line chat, no progress indicator, missing navigation).

**Priority fixes for Wolf's next visit:**
1. Persist chat history across navigation (Critical)
2. Pass current chapter context to Pyri's chat (Critical)
3. Add a link to the knowledge graph from the reading interface (High)
4. Expand chat input to multi-line textarea (High)
5. Label the highlight tooltip icons (High)
6. Add explanatory text to mental model properties (High)
7. Preserve reading position on return (High)
