#!/usr/bin/env node

const { execSync } = require('child_process');
const fs = require('fs');
const path = require('path');

/**
 * Generate vanilla JavaScript API client from OpenAPI specification
 */
class JavaScriptClientGenerator {
    constructor() {
        this.specUrl = 'http://localhost/api/openapi-spec';
        this.tempOutputDir = './temp-api-client';
        this.finalOutputDir = './s3/assets/js/open-api';
        this.configFile = './openapi-generator-config.json';
    }

    async generate() {
        console.log('🚀 Generating JavaScript API client...');

        // Clean up previous generations
        this.cleanup();

        // Create directories
        this.createDirectories();

        // Create generator configuration
        this.createGeneratorConfig();

        try {
            // Generate client code
            console.log('📦 Generating client files...');
            execSync(`npx @openapitools/openapi-generator-cli generate \
                -i ${this.specUrl} \
                -g javascript \
                -o ${this.tempOutputDir} \
                -c ${this.configFile}`, 
                { stdio: 'inherit' }
            );

            console.log('✅ JavaScript client generated successfully!');
            
            // Move and organize generated files
            this.organizeGeneratedFiles();
            
            // Create wrapper classes
            this.createAPIWrapper();
            
            // Create HTML include template
            this.createHTMLIncludeTemplate();
            
            console.log('✅ API client setup complete!');
            console.log(`📁 Files generated in: ${this.finalOutputDir}`);
            
        } catch (error) {
            console.error('❌ Failed to generate client:', error.message);
            process.exit(1);
        } finally {
            // Cleanup temporary files
            this.cleanup();
        }
    }

    createDirectories() {
        if (!fs.existsSync(this.finalOutputDir)) {
            fs.mkdirSync(this.finalOutputDir, { recursive: true });
        }
    }

    createGeneratorConfig() {
        const config = {
            projectName: 'pyri-api-client',
            projectVersion: '1.0.0',
            usePromises: true,
            useES6: true,
            moduleName: 'PyriApiClient',
            invokerPackage: 'pyri.api'
        };

        fs.writeFileSync(this.configFile, JSON.stringify(config, null, 2));
    }

    organizeGeneratedFiles() {
        console.log('📁 Organizing generated files...');
        
        // Copy essential files to final directory
        const generatedDir = path.join(this.tempOutputDir, 'src');
        
        if (fs.existsSync(generatedDir)) {
            // Copy the entire src directory
            this.copyDir(generatedDir, path.join(this.finalOutputDir, 'generated'));
        }

        // Copy package.json and other metadata if needed
        const packageJsonPath = path.join(this.tempOutputDir, 'package.json');
        if (fs.existsSync(packageJsonPath)) {
            fs.copyFileSync(packageJsonPath, path.join(this.finalOutputDir, 'package.json'));
        }
    }

    copyDir(src, dest) {
        fs.mkdirSync(dest, { recursive: true });
        
        const entries = fs.readdirSync(src, { withFileTypes: true });
        
        for (let entry of entries) {
            const srcPath = path.join(src, entry.name);
            const destPath = path.join(dest, entry.name);
            
            if (entry.isDirectory()) {
                this.copyDir(srcPath, destPath);
            } else {
                fs.copyFileSync(srcPath, destPath);
            }
        }
    }

    createAPIWrapper() {
        console.log('🔧 Creating API wrapper...');
        
        const wrapperContent = `/**
 * Pyri API Client Wrapper
 * Auto-generated wrapper for the Pyri API using vanilla JavaScript and fetch
 */

/**
 * Main Pyri API Client class
 */
class PyriAPIClient {
    constructor(options = {}) {
        this.baseURL = options.baseURL || window.location.origin + '/api';
        this.defaultHeaders = {
            'Content-Type': 'application/json',
            ...options.headers
        };
        
        // Remove trailing slash from baseURL
        this.baseURL = this.baseURL.replace(/\\/$/, '');
        
        // Initialize API modules
        this.user = new UserAPI(this);
        this.library = new LibraryAPI(this);
        this.notes = new NotesAPI(this);
        this.writing = new WritingAPI(this);
        this.chat = new ChatAPI(this);
    }

    /**
     * Make HTTP request with fetch
     */
    async request(method, path, options = {}) {
        const url = this.baseURL + (path.startsWith('/') ? path : '/' + path);
        
        const config = {
            method: method.toUpperCase(),
            headers: {
                ...this.defaultHeaders,
                ...options.headers
            }
        };

        // Add body for non-GET requests
        if (options.body && method.toUpperCase() !== 'GET') {
            config.body = typeof options.body === 'string' 
                ? options.body 
                : JSON.stringify(options.body);
        }

        // Add query parameters
        let finalUrl = url;
        if (options.params) {
            const searchParams = new URLSearchParams();
            Object.entries(options.params).forEach(([key, value]) => {
                if (value !== null && value !== undefined) {
                    searchParams.append(key, value.toString());
                }
            });
            const queryString = searchParams.toString();
            if (queryString) {
                finalUrl += (finalUrl.includes('?') ? '&' : '?') + queryString;
            }
        }

        try {
            const response = await fetch(finalUrl, config);
            
            if (!response.ok) {
                let errorData;
                try {
                    errorData = await response.json();
                } catch (e) {
                    errorData = { message: response.statusText };
                }
                throw new APIError(
                    errorData.message || \`HTTP \${response.status}: \${response.statusText}\`, 
                    response.status, 
                    errorData
                );
            }

            // Handle empty responses
            const contentType = response.headers.get('content-type');
            if (contentType && contentType.includes('application/json')) {
                return await response.json();
            } else {
                const text = await response.text();
                return text || null;
            }
        } catch (error) {
            if (error instanceof APIError) {
                throw error;
            }
            throw new APIError(error.message, 0, error);
        }
    }

    /**
     * GET request helper
     */
    async get(path, params = {}) {
        return this.request('GET', path, { params });
    }

    /**
     * POST request helper
     */
    async post(path, body = null, options = {}) {
        return this.request('POST', path, { body, ...options });
    }

    /**
     * PUT request helper
     */
    async put(path, body = null, options = {}) {
        return this.request('PUT', path, { body, ...options });
    }

    /**
     * DELETE request helper
     */
    async delete(path, options = {}) {
        return this.request('DELETE', path, options);
    }

    /**
     * Set authentication token
     */
    setAuthToken(token) {
        this.defaultHeaders['Authorization'] = \`Bearer \${token}\`;
    }

    /**
     * Clear authentication
     */
    clearAuth() {
        delete this.defaultHeaders['Authorization'];
    }

    /**
     * Generic request wrapper with error handling
     */
    async safeRequest(apiCall) {
        try {
            const result = await apiCall();
            return {
                success: true,
                data: result
            };
        } catch (error) {
            console.error('API request failed:', error);
            
            return {
                success: false,
                error: error.message,
                status: error.status || 0,
                details: error.details || error
            };
        }
    }
}

/**
 * API Error class
 */
class APIError extends Error {
    constructor(message, status = 0, details = null) {
        super(message);
        this.name = 'APIError';
        this.status = status;
        this.details = details;
    }
}

/**
 * User API methods
 */
class UserAPI {
    constructor(client) {
        this.client = client;
    }

    async getProfile() {
        return this.client.get('/user-profile');
    }

    async updateProfile(profileData) {
        return this.client.post('/user-profile', profileData);
    }

    async getPreferences() {
        return this.client.get('/settings-user-profile-preferences');
    }

    async updatePreferences(preferences) {
        return this.client.post('/settings-user-profile-preferences', preferences);
    }
}

/**
 * Library API methods
 */
class LibraryAPI {
    constructor(client) {
        this.client = client;
    }

    async getBooks(params = {}) {
        return this.client.get('/library', params);
    }

    async searchBooks(query, filters = {}) {
        return this.client.get('/library/search', { 
            q: query, 
            ...filters 
        });
    }

    async getBookInfo(bookId) {
        return this.client.get('/book-info', { book_id: bookId });
    }

    async addBook(bookData) {
        return this.client.post('/library/gutenberg-import', bookData);
    }

    async getGenres() {
        return this.client.get('/library/genres');
    }

    async searchGutenberg(query) {
        return this.client.get('/library/gutenberg-search', { q: query });
    }

    async getGutenbergTopics() {
        return this.client.get('/library/gutenberg-topics');
    }

    async requestBook(requestData) {
        return this.client.post('/library/book-request', requestData);
    }
}

/**
 * Notes API methods
 */
class NotesAPI {
    constructor(client) {
        this.client = client;
    }

    async getBookNotes(bookId) {
        return this.client.get('/notes', { book_id: bookId });
    }

    async createNote(noteData) {
        return this.client.post('/notes', noteData);
    }

    async updateNote(noteId, noteData) {
        return this.client.put(\`/notes/\${noteId}\`, noteData);
    }

    async deleteNote(noteId) {
        return this.client.delete(\`/notes/\${noteId}\`);
    }
}

/**
 * Writing API methods
 */
class WritingAPI {
    constructor(client) {
        this.client = client;
    }

    async getWritings(params = {}) {
        return this.client.get('/research-creator/writing-projects', params);
    }

    async createWriting(writingData) {
        return this.client.post('/research-creator/writing-projects', writingData);
    }

    async updateWriting(writingId, writingData) {
        return this.client.put(\`/research-creator/writing-projects/\${writingId}\`, writingData);
    }

    async deleteWriting(writingId) {
        return this.client.delete(\`/research-creator/writing-projects/\${writingId}\`);
    }

    async searchWritings(query) {
        return this.client.get('/research-creator/writing-search', { q: query });
    }

    async getWritingCategories() {
        return this.client.get('/writing-categories');
    }
}

/**
 * Chat/AI API methods
 */
class ChatAPI {
    constructor(client) {
        this.client = client;
    }

    async sendMessage(messageData) {
        return this.client.post('/chat', messageData);
    }

    async getConversation(conversationId) {
        return this.client.get('/chat_conversation', { 
            conversation_id: conversationId 
        });
    }

    async ragQuery(queryData) {
        return this.client.post('/rag-query', queryData);
    }

    async ragResponse(responseData) {
        return this.client.post('/rag-response', responseData);
    }

    async vectorSearch(searchData) {
        return this.client.post('/vector-search', searchData);
    }

    async getSimilarContent(contentData) {
        return this.client.post('/similar-content', contentData);
    }

    async getEmbeddingStatus() {
        return this.client.get('/embedding_status');
    }
}

// Create default instance
const pyriAPI = new PyriAPIClient();

// Make available globally
window.PyriAPIClient = PyriAPIClient;
window.APIError = APIError;
window.pyriAPI = pyriAPI;

// Export for module systems (if needed)
if (typeof module !== 'undefined' && module.exports) {
    module.exports = { 
        PyriAPIClient, 
        APIError, 
        UserAPI, 
        LibraryAPI, 
        NotesAPI, 
        WritingAPI, 
        ChatAPI,
        pyriAPI 
    };
}`;

        fs.writeFileSync(
            path.join(this.finalOutputDir, 'pyri-api-client.js'), 
            wrapperContent
        );
    }

    createHTMLIncludeTemplate() {
        console.log('📄 Creating HTML include template...');
        
        const includeContent = `<!-- Pyri API Client JavaScript includes -->
<!-- Include this file in your HTML pages to use the API client -->

<!-- Main API client (includes all functionality) -->
<script src="/s3/assets/js/open-api/pyri-api-client.js"></script>

<!-- 
Usage examples:

// Basic usage with error handling
const result = await pyriAPI.safeRequest(() => 
    pyriAPI.library.getBooks({ page: 1, limit: 20 })
);

if (result.success) {
    console.log('Books:', result.data);
} else {
    console.error('Error:', result.error);
}

// Direct usage (throws errors)
try {
    const books = await pyriAPI.library.getBooks();
    console.log('Books:', books);
} catch (error) {
    console.error('API Error:', error);
}

// Authentication
pyriAPI.setAuthToken('your-jwt-token-here');

// Custom instance
const customAPI = new PyriAPIClient({
    baseURL: 'https://api.example.com',
    headers: { 'X-Custom-Header': 'value' }
});

// Available API modules:
// - pyriAPI.user.*       (User profile, preferences)
// - pyriAPI.library.*    (Books, search, genres)
// - pyriAPI.notes.*      (Reading notes and annotations)
// - pyriAPI.writing.*    (Writing projects and research)  
// - pyriAPI.chat.*       (AI chat, RAG queries, vector search)
-->`;

        fs.writeFileSync(
            path.join(this.finalOutputDir, 'pyri-api-includes.html'), 
            includeContent
        );
    }

    cleanup() {
        // Remove temporary files
        if (fs.existsSync(this.tempOutputDir)) {
            fs.rmSync(this.tempOutputDir, { recursive: true, force: true });
        }
        
        if (fs.existsSync(this.configFile)) {
            fs.unlinkSync(this.configFile);
        }
    }
}

// Run generator if called directly
if (require.main === module) {
    const generator = new JavaScriptClientGenerator();
    generator.generate().catch(error => {
        console.error('Generator failed:', error);
        process.exit(1);
    });
}

module.exports = { JavaScriptClientGenerator };