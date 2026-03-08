I want to add a PKG - Personal Knowledge Graph for each user. This feature is part of the 025, 025b. Check the feature requirements in 025. Add necessary tables. Extend functionality of the PyriChatAgent with a PKG module in a separate class. The agent should measure a reader's knowledge and add nodes to the PKG and connections between nodes based on the user's reading progress, book content, annotations, and also writings (TBD) and assessments (TBD). Create a plan for this feature in the plans folder, and a progress file in the progress folder. 

**IMPORTANT: Based on PRD analysis, the PKG should be used in the chat agent with triage logic:**
- **Clarification Intent** (facts, definitions): RAG-first with minimal PKG
- **Synthesis Intent** (explanations, connections): PKG-first with RAG supplement  
- **Socratic Challenge**: PKG-driven questions for contradictions/high mastery

The PKG should give suitable answers based on user's current knowledge in a topic. Use bloom taxonomy levels for the PKG (see database tables as this is mentioned in some user settings tables).

**IMPORTANT: Implement with database-agnostic factory pattern** - MySQL as testing platform, but support Neo4j/hybrid implementations. The PKG factory should create different implementations based on configuration (mysql/neo4j/hybrid/memory for testing).

In order to get a better understanding, please research thoroughly the references folder for task 025 to meet the requirements. The task should include the triage and calculation of whether RAG or PKG gets priority based on intent classification. I want the task to be 100% clear, ask if there is a need for clarification about structure or business logic.