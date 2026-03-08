# Feature 025d: Personal Knowledge Graph (PKG) Module - Implementation Plan

**Feature ID**: 025d-knowledge-graph-module  
**Priority**: High  
**Dependencies**: Feature 025 (Vector Database), Feature 025c (PyriChatAgent), NeuronAI Framework  
**Estimated Duration**: 15-20 hours (2-3 working days)  
**Purpose**: Complete Feature 025b Step 5 - Knowledge Graph Context Integration

## Overview

Implement a **database-agnostic Personal Knowledge Graph (PKG) module** with factory pattern architecture that integrates with NeuronAI framework to provide knowledge-aware context for PyriChatAgent responses. Based on comprehensive PRD analysis, this module implements **triage-aware processing** where PKG usage varies by intent classification.

## Core Requirements from Analysis

### From PRD Analysis - Triage Logic (CRITICAL):
- **Intent Classification**: Distinguish Clarification vs Synthesis intent with high accuracy
- **Mode 1 - Clarification**: RAG-first with minimal PKG (facts, definitions)
- **Mode 2 - Contextual Synthesis**: PKG-first with RAG supplement (explanations, connections)  
- **Mode 3 - Socratic Challenge**: PKG-driven questions (contradictions, high mastery)
- **Performance Target**: <30% RAG-only responses (limited to Clarification mode)
- **PKG Connection Rate**: >70% of Synthesis/Challenge interactions include PKG context

### Database-Agnostic Architecture:
- **Factory Pattern**: Support MySQL (testing platform), Neo4j, Hybrid implementations
- **Configuration-Driven**: Easy switching between database types via environment variables
- **Testing Strategy**: MySQL foundation with pluggable alternatives
- **Performance Optimization**: Different implementations optimized for different use cases

### From Questions Analysis:
- **70% Analysis/Evaluation Level Queries**: Advanced intellectual engagement requiring sophisticated PKG
- **Cross-Book Synthesis**: "Magic Moments" connecting concepts across multiple books
- **Temporal Learning Tracking**: Understanding user's evolving perspective over time
- **Meta-Cognitive Awareness**: Helping users understand their own learning patterns

### From System Diagram Analysis:
- **Real-Time Performance**: Sub-second response for reading flow preservation
- **Context Awareness**: Integration with current reading position and highlights
- **Conversation Continuity**: Maintain PKG context across chat sessions

## Technical Architecture - NeuronAI Integration

### Core PKG Components

#### 1. PKGVectorStore (extends NeuronAI VectorStoreInterface)
```php
namespace PyriAI\PKG;

use NeuronAI\RAG\VectorStore\VectorStoreInterface;
use NeuronAI\RAG\Document;

class PKGVectorStore implements VectorStoreInterface
{
    private PersonalKnowledgeGraph $pkg;
    private int $userId;
    
    public function __construct(int $userId) {
        $this->userId = $userId;
        $this->pkg = new PersonalKnowledgeGraph($userId);
    }
    
    public function addDocument(Document $document): void;
    public function addDocuments(array $documents): void;
    
    // Enhanced similarity search with PKG priority
    public function similaritySearch(array $embedding, int $k = 4): iterable {
        // 1. Search PKG knowledge nodes first
        // 2. Fall back to regular vector search
        // 3. Rank results by PKG relevance + vector similarity
    }
    
    // PKG-specific methods
    public function getKnowledgeNodes(string $concept): array;
    public function getBloomLevelContext(string $concept): int;
    public function getCrossBookConnections(string $concept): array;
}
```

#### 2. PKGDocument (extends NeuronAI Document)
```php
namespace PyriAI\PKG;

use NeuronAI\RAG\Document;

class PKGDocument extends Document
{
    public int $bloomTaxonomyLevel = 1;
    public string $conceptName;
    public string $intellectualDomain;
    public float $confidenceScore = 0.0;
    public ?DateTime $lastReinforced = null;
    public array $crossBookConnections = [];
    public array $userEvidence = [];
    
    public function __construct(
        string $content = '',
        string $conceptName = '',
        int $bloomLevel = 1
    ) {
        parent::__construct($content);
        $this->conceptName = $conceptName;
        $this->bloomTaxonomyLevel = $bloomLevel;
    }
}
```

#### 3. PKG-Enhanced PyriChatAgent
```php
namespace PyriAI;

use NeuronAI\Agent;
use NeuronAI\RAG\RAG;
use PyriAI\PKG\PKGVectorStore;
use PyriAI\PKG\PersonalKnowledgeGraph;

class PyriChatAgent extends Agent
{
    private PersonalKnowledgeGraph $pkg;
    private PKGVectorStore $pkgStore;
    
    public function setPersonalKnowledgeGraph(PersonalKnowledgeGraph $pkg): self {
        $this->pkg = $pkg;
        $this->pkgStore = new PKGVectorStore($this->userId);
        return $this;
    }
    
    // Override chat method to include PKG context
    public function chat(Message|array $messages): Message {
        // 1. Analyze query for PKG concepts
        // 2. Retrieve PKG context based on query
        // 3. Enhance system prompt with PKG knowledge
        // 4. Call parent chat with enhanced context
        // 5. Update PKG based on interaction
    }
    
    // PKG-aware response generation
    protected function generatePKGAwareResponse(string $query): string {
        $pkgContext = $this->pkg->getRelevantContext($query);
        $bloomLevel = $this->pkg->assessUserBloomLevel($query);
        
        // Adjust response complexity based on Bloom level
        return $this->calibrateResponseToBlooomLevel($response, $bloomLevel);
    }
}
```

### Database Schema (PKG Module Only)

#### pkg_knowledge_nodes
```sql
CREATE TABLE pkg_knowledge_nodes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    concept VARCHAR(255) NOT NULL,
    concept_normalized VARCHAR(255) NOT NULL,
    intellectual_domain_id INT NULL,
    bloom_taxonomy_level TINYINT DEFAULT 1,
    confidence_score DECIMAL(3,2) DEFAULT 0.00,
    evidence_count INT DEFAULT 0,
    first_encountered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_reinforced_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (intellectual_domain_id) REFERENCES user_intellectual_domains(id) ON DELETE SET NULL,
    UNIQUE KEY uk_user_concept (user_id, concept_normalized),
    INDEX idx_bloom_level (bloom_taxonomy_level),
    INDEX idx_confidence (confidence_score)
);
```

#### pkg_knowledge_evidence
```sql
CREATE TABLE pkg_knowledge_evidence (
    id INT AUTO_INCREMENT PRIMARY KEY,
    knowledge_node_id INT NOT NULL,
    evidence_type ENUM('reading_progress', 'user_note', 'highlight', 'chat_interaction') NOT NULL,
    source_type ENUM('book', 'note', 'highlight', 'chat') NOT NULL,
    source_id INT NOT NULL,
    bloom_level_demonstrated TINYINT NOT NULL,
    evidence_strength DECIMAL(3,2) DEFAULT 0.50,
    evidence_text TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (knowledge_node_id) REFERENCES pkg_knowledge_nodes(id) ON DELETE CASCADE,
    INDEX idx_evidence_type (evidence_type),
    INDEX idx_bloom_demonstrated (bloom_level_demonstrated)
);
```

#### pkg_concept_relationships
```sql
CREATE TABLE pkg_concept_relationships (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    source_node_id INT NOT NULL,
    target_node_id INT NOT NULL,
    relationship_type ENUM('contradicts', 'supports', 'builds_upon', 'applies_to', 'synthesizes') NOT NULL,
    relationship_strength DECIMAL(3,2) DEFAULT 0.50,
    discovered_through ENUM('reading_sequence', 'note_analysis', 'vector_similarity', 'chat_interaction') NOT NULL,
    supporting_evidence TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (source_node_id) REFERENCES pkg_knowledge_nodes(id) ON DELETE CASCADE,
    FOREIGN KEY (target_node_id) REFERENCES pkg_knowledge_nodes(id) ON DELETE CASCADE,
    UNIQUE KEY uk_relationship (source_node_id, target_node_id, relationship_type)
);
```

## Implementation Steps

### Phase 1: Core Interfaces & Factory (6 hours)
1. **Step 1**: Create PKG Core Interfaces (2 hours)
   - PersonalKnowledgeGraphInterface with triage methods
   - IntentPlannerInterface for classification logic
   - MasteryTrackerInterface with Bloom's taxonomy
   - PKGFactoryInterface for database abstraction

2. **Step 2**: Implement Intent Planner (2 hours)
   - Query classification (Clarification vs Synthesis)
   - Execution mode determination based on Bloom level
   - Triage accuracy optimization

3. **Step 3**: Build PKG Factory (1 hour)
   - Environment-based configuration
   - Support for mysql/neo4j/hybrid/memory types
   - Connection management and dependency injection

4. **Step 4**: Create Configuration System (1 hour)
   - PKGConfig class with environment variables
   - Factory instantiation helpers
   - Type validation and error handling

### Phase 2: MySQL Implementation (Testing Platform) (8 hours)
5. **Step 5**: MySQLPersonalKnowledgeGraph (4 hours)
   - Triage-aware methods (getHighRelevanceConnection, synthesizeWithPKG, detectContradictions)
   - Rapid query implementation (<200ms requirement)
   - Cross-book connection algorithms
   
6. **Step 6**: MySQLMasteryTracker (2 hours)
   - Bloom's taxonomy level tracking
   - ZPD calculation and mastery calibration
   - Evidence-based assessment

7. **Step 7**: Database Schema & Migrations (2 hours)
   - pkg_knowledge_nodes with rapid query indexes
   - pkg_knowledge_evidence for mastery assessment
   - pkg_concept_relationships for cross-book synthesis

### Phase 3: NeuronAI Integration with Triage (6 hours)
8. **Step 8**: Enhanced PyriChatAgent with Triage Logic (3 hours)
   - Implement intent classification in chat method
   - Mode-specific execution (Clarification/Synthesis/Challenge)
   - PKG-first vs RAG-first processing based on intent

9. **Step 9**: PKGVectorStoreAdapter for NeuronAI (2 hours)
   - Implement VectorStoreInterface with PKG delegation
   - Triage-aware similarity search
   - Integration with existing embeddings

10. **Step 10**: PKG Update Mechanisms (1 hour)
    - Update knowledge nodes from chat interactions
    - Evidence tracking and confidence scoring
    - Cross-book relationship discovery

### Phase 4: Alternative Implementations (6 hours)
11. **Step 11**: Neo4jPersonalKnowledgeGraph (3 hours)
    - Graph-based relationship traversal
    - Native contradiction detection
    - Optimized cross-book synthesis

12. **Step 12**: HybridPersonalKnowledgeGraph (2 hours)
    - MySQL + Vector DB combination
    - Load balancing between implementations
    - Performance optimization strategies

13. **Step 13**: MemoryPersonalKnowledgeGraph (1 hour)
    - In-memory implementation for testing
    - Mock data generation for fast tests

### Phase 5: Testing & Validation (4 hours)
14. **Step 14**: Triage Accuracy Testing (2 hours)
    - Intent classification validation
    - Mode selection accuracy measurement
    - PKG connection rate verification

15. **Step 15**: Performance Testing (1 hour)
    - <200ms rapid query validation
    - Database switching performance comparison
    - Load testing with multiple implementations

16. **Step 16**: Console Scripts & Utilities (1 hour)
    - `php scripts/test_pkg_implementations.php --type=mysql|neo4j|hybrid`
    - PKG performance comparison tools
    - Migration utilities between implementations

## PKG-Enhanced Response Flow

### Query Processing Pipeline:
1. **Query Analysis**: Extract concepts and intellectual domains
2. **PKG Context Retrieval**: Get relevant knowledge nodes and relationships
3. **Bloom Level Assessment**: Determine user's mastery level for concepts
4. **Response Calibration**: Adjust complexity to user's ZPD
5. **Cross-Book Synthesis**: Include connections from other readings
6. **Evidence Integration**: Reference user's previous notes and highlights
7. **PKG Update**: Record new evidence and adjust confidence scores

### Example Enhanced Response:
```
User Query: "How does Friedman's view on money relate to what I learned about Austrian economics?"

PKG Processing:
- Concept: "Austrian Economics" (Bloom Level 4 - Analysis)
- Related Nodes: Hayek, Mises, Gold Standard
- Cross-Book Connections: User's Mises notes, Hayek highlights
- Evidence: 12 annotations across 3 books
- Confidence: 0.85

Enhanced Response: "Based on your understanding of Austrian economics from your Mises and Hayek readings, Friedman diverges significantly on monetary policy. While you noted Austrian preference for gold standard in your Mises annotations, Friedman accepted fiat currency with rules-based constraints..."
```

## Success Criteria

### Technical Validation
- [ ] PKG nodes accurately extracted from user reading patterns
- [ ] Bloom taxonomy assessment correlates with user demonstration levels
- [ ] Cross-book connections provide meaningful synthesis
- [ ] Response complexity properly calibrated to user mastery
- [ ] Real-time performance <2s for PKG context retrieval

### User Experience Validation  
- [ ] Chat responses demonstrate awareness of user's previous readings
- [ ] Complexity matches user's demonstrated understanding level
- [ ] Cross-book connections feel natural and insightful
- [ ] Knowledge gaps accurately identified and addressed
- [ ] Learning progression visible over time

### Integration Validation
- [ ] Seamless integration with existing PyriChatAgent
- [ ] Proper NeuronAI framework compliance
- [ ] No performance degradation in reading interface
- [ ] PKG data successfully enhances Feature 025b completion

## NeuronAI Framework Compliance

### Agent Pattern Compliance:
- Extends existing Agent architecture
- Maintains chat history compatibility
- Preserves tool integration capabilities
- Follows NeuronAI event system

### RAG Pattern Enhancement:
- PKGVectorStore implements VectorStoreInterface
- PKGDocument extends base Document class
- Compatible with existing embeddings providers
- Maintains similarity search interface

### Event System Integration:
- PKG updates trigger NeuronAI events
- Knowledge node changes observable
- Learning progression trackable
- Integration with existing monitoring

## Risk Mitigation

### Technical Risks
- **Complex PKG Algorithms**: Start with simple implementations, iterate based on user feedback
- **Performance Impact**: Implement caching and optimize database queries
- **NeuronAI Compatibility**: Follow framework patterns strictly, extensive testing

### User Experience Risks
- **Over-Complex Responses**: Conservative Bloom level assessment initially
- **Inaccurate PKG Data**: Allow manual correction and learning from feedback
- **Context Overload**: Limit PKG context to most relevant nodes

---

**Dependencies**: 
- Feature 025: Vector Database (Available)
- Feature 025c: PyriChatAgent (Available)  
- NeuronAI Framework (Available)
- User cognitive preferences system (Available)

**Integration Target**: Complete Feature 025b Step 5 - Knowledge Graph Context Integration
**Timeline**: 30 hours focused development (4-5 working days)
**Priority**: High - Required to complete Feature 025b
**Framework Compliance**: Full NeuronAI Agent and RAG pattern compliance