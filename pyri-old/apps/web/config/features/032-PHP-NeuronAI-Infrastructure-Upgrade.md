# Feature 032: PHP and NeuronAI Infrastructure Upgrade

## Feature Overview
Upgrade the core infrastructure to PHP 8.1+ and NeuronAI 1.16.17 to modernize the AI system, eliminate technical debt, and unlock advanced framework capabilities.

## Business Justification
- **Technical Debt Reduction**: Eliminate 34+ raw SQL queries with tested framework methods
- **Improved Reliability**: Better error handling, validation, and multi-database support
- **Future-Proofing**: Access to latest AI features and security updates
- **Maintenance Reduction**: Replace 189 lines of custom chat history code with framework solution
- **Scalability**: Multi-database support for future growth

## Technical Requirements

### Current State
- **PHP Version**: 8.0.9 (EOL November 2023)
- **NeuronAI Version**: 1.8.19 (April 2025)
- **Raw SQL Queries**: 34+ across chat, agent, and PKG systems
- **Custom Code**: 189 lines of DatabaseChatHistory implementation

### Target State
- **PHP Version**: 8.1+ (Latest LTS with active support)
- **NeuronAI Version**: 1.16.17 (Latest stable, August 2025)
- **Database Operations**: Framework-managed with MySQL Toolkit
- **Chat History**: Built-in SQLChatHistory implementation

## Impact Analysis

### Systems Affected
1. **Chat Agent System** (`components/ai/`)
   - PyriChatAgent.php
   - DatabaseChatHistory.php
   - SpecializedAgentManager.php
   - ConfigurableAgent.php

2. **PKG Knowledge Graph** (`components/pkg/`)
   - PersonalKnowledgeGraph.php
   - MySQLPersonalKnowledgeGraph.php
   - PKGVectorStore.php
   - VectorIntentPlanner.php

3. **Triage System** (`components/ai/`)
   - TriageAwarePyriChatAgent.php
   - SpecializedAgentManager.php

4. **Environment Configuration**
   - composer.json (PHP version constraint)
   - Docker configuration
   - Apache/PHP configuration

### Risk Assessment
- **High Risk**: Core PKG operations (critical data integrity)
- **Medium Risk**: Agent management and triage system
- **Low Risk**: Chat history migration (well-tested replacement)

## User Stories

### As a System Administrator
- I want the system to run on a supported PHP version for security updates
- I want reduced maintenance overhead from framework-managed database operations
- I want better error handling and debugging capabilities

### As a Developer
- I want to use modern NeuronAI features for AI operations
- I want to eliminate raw SQL queries for better maintainability
- I want multi-database support for future scaling needs

### As an End User
- I want improved chat reliability and response times
- I want better AI accuracy from enhanced framework features
- I want seamless operation during the upgrade (no downtime)

## Acceptance Criteria

### Infrastructure Upgrade
- [ ] PHP 8.1+ successfully deployed and tested
- [ ] NeuronAI 1.16.17 installed and compatible
- [ ] All existing functionality preserved
- [ ] Performance maintained or improved

### Database Operations
- [ ] Chat history migrated to SQLChatHistory
- [ ] Agent management using MySQL Toolkit
- [ ] PKG operations using framework methods
- [ ] All raw SQL queries eliminated

### New Capabilities
- [ ] Multi-database support configured
- [ ] Workflow serialization implemented for long PKG tasks
- [ ] OpenAI strict mode enabled for concept extraction
- [ ] Enhanced error handling and logging

### Quality Assurance
- [ ] Comprehensive test suite passes
- [ ] Performance benchmarks maintained
- [ ] Data integrity validated
- [ ] Rollback capability tested

## Dependencies
- **Blocking**: PHP environment upgrade
- **Blocking**: Comprehensive testing strategy
- **Related**: PKG system enhancements (025d)
- **Related**: Chat agent improvements (025c)

## Technical Debt Eliminated
- **189 lines** of custom DatabaseChatHistory code
- **34+ raw SQL queries** across the system
- **Custom encryption/security** implementations
- **Manual context window** management
- **Database-specific** query handling

## New Framework Features Unlocked
- **YouTube Toolkit**: Video transcription and metadata extraction
- **MySQL/PostgreSQL/SQLite Toolkits**: Database-agnostic operations
- **Workflow Serialization**: Long-running task persistence
- **OpenAI Strict Mode**: Reliable structured output
- **Enhanced MCP Support**: Better external tool integration

## Success Metrics
- **Code Reduction**: 189+ lines of custom code eliminated
- **Query Elimination**: 34+ raw SQL queries replaced
- **Error Rate**: <1% degradation during migration
- **Performance**: No more than 5% response time increase
- **Reliability**: 99.9% uptime during phased rollout

## Rollback Strategy
- **Docker Images**: Maintain PHP 8.0 and NeuronAI 1.8 images
- **Database Migration**: Reversible schema changes only
- **Feature Flags**: Toggle between old and new implementations
- **Data Backup**: Full system backup before migration

## Documentation Requirements
- [ ] PHP upgrade procedures
- [ ] NeuronAI migration guide
- [ ] Database operation changes
- [ ] New feature usage examples
- [ ] Troubleshooting guide

## Timeline Estimate
- **Phase 1** (Infrastructure): 1-2 weeks
- **Phase 2** (Chat History): 1 week
- **Phase 3** (Agent System): 2-3 weeks
- **Phase 4** (PKG Migration): 3-4 weeks
- **Total**: 7-10 weeks

## Implementation Priority
**Priority**: High
**Urgency**: Medium (PHP 8.0 approaching EOL)
**Complexity**: High
**Business Value**: High

## Related Features
- 025c: Pyri Chat with Neuron Agent
- 025d: Knowledge Graph Module
- 031: Admin Ticket Support
- 028: Admin AI Performance Metrics