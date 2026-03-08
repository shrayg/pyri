<?php
/**
 * Draw.io Diagram Analyzer
 * Parses draw.io XML files to extract diagram structure
 */

class DrawioAnalyzer {
    private $xml;
    private $cells = [];
    
    public function __construct($filePath) {
        $content = file_get_contents($filePath);
        
        // Draw.io files are often base64 encoded and compressed
        if (strpos($content, '<mxfile') === false) {
            // Try to decode if it's encoded
            $decoded = base64_decode($content);
            if ($decoded !== false) {
                $content = gzinflate($decoded);
            }
        }
        
        $this->xml = simplexml_load_string($content);
        $this->parseCells();
    }
    
    private function parseCells() {
        // Navigate through the XML structure
        foreach ($this->xml->diagram->mxGraphModel->root->mxCell as $cell) {
            $attrs = $cell->attributes();
            
            $cellData = [
                'id' => (string)$attrs['id'],
                'value' => (string)$attrs['value'],
                'style' => (string)$attrs['style'],
                'parent' => (string)$attrs['parent'],
                'vertex' => isset($attrs['vertex']) ? (string)$attrs['vertex'] : null,
                'edge' => isset($attrs['edge']) ? (string)$attrs['edge'] : null,
                'source' => isset($attrs['source']) ? (string)$attrs['source'] : null,
                'target' => isset($attrs['target']) ? (string)$attrs['target'] : null,
            ];
            
            // Extract geometry if present
            if (isset($cell->mxGeometry)) {
                $geo = $cell->mxGeometry->attributes();
                $cellData['geometry'] = [
                    'x' => (string)$geo['x'],
                    'y' => (string)$geo['y'],
                    'width' => (string)$geo['width'],
                    'height' => (string)$geo['height'],
                ];
            }
            
            $this->cells[$cellData['id']] = $cellData;
        }
    }
    
    public function getComponents() {
        $components = [];
        
        foreach ($this->cells as $cell) {
            if ($cell['vertex'] === '1' && !empty($cell['value'])) {
                $type = $this->detectComponentType($cell['style']);
                $components[] = [
                    'name' => $cell['value'],
                    'type' => $type,
                    'id' => $cell['id'],
                    'style' => $cell['style']
                ];
            }
        }
        
        return $components;
    }
    
    public function getRelationships() {
        $relationships = [];
        
        foreach ($this->cells as $cell) {
            if ($cell['edge'] === '1') {
                $source = $this->cells[$cell['source']] ?? null;
                $target = $this->cells[$cell['target']] ?? null;
                
                if ($source && $target) {
                    $relationships[] = [
                        'from' => $source['value'] ?? 'Unknown',
                        'to' => $target['value'] ?? 'Unknown',
                        'label' => $cell['value'] ?? '',
                        'type' => $this->detectRelationType($cell['style'])
                    ];
                }
            }
        }
        
        return $relationships;
    }
    
    private function detectComponentType($style) {
        if (strpos($style, 'rounded=1') !== false) return 'process';
        if (strpos($style, 'shape=cylinder') !== false) return 'database';
        if (strpos($style, 'shape=document') !== false) return 'document';
        if (strpos($style, 'shape=cloud') !== false) return 'cloud';
        if (strpos($style, 'shape=hexagon') !== false) return 'service';
        return 'component';
    }
    
    private function detectRelationType($style) {
        if (strpos($style, 'dashed=1') !== false) return 'optional';
        if (strpos($style, 'endArrow=none') !== false) return 'association';
        if (strpos($style, 'endArrow=block') !== false) return 'inheritance';
        return 'dependency';
    }
    
    public function generateFeatureStructure() {
        $components = $this->getComponents();
        $relationships = $this->getRelationships();
        
        return [
            'components' => $components,
            'relationships' => $relationships,
            'summary' => [
                'total_components' => count($components),
                'total_relationships' => count($relationships),
                'component_types' => array_count_values(array_column($components, 'type'))
            ]
        ];
    }
}

// Example usage
if (php_sapi_name() === 'cli' && isset($argv[1])) {
    $analyzer = new DrawioAnalyzer($argv[1]);
    $structure = $analyzer->generateFeatureStructure();
    
    echo "=== Diagram Analysis ===\n\n";
    echo "Components:\n";
    foreach ($structure['components'] as $comp) {
        echo "- {$comp['name']} ({$comp['type']})\n";
    }
    
    echo "\nRelationships:\n";
    foreach ($structure['relationships'] as $rel) {
        echo "- {$rel['from']} -> {$rel['to']}";
        if ($rel['label']) echo " [{$rel['label']}]";
        echo " ({$rel['type']})\n";
    }
    
    echo "\nSummary:\n";
    echo json_encode($structure['summary'], JSON_PRETTY_PRINT) . "\n";
}