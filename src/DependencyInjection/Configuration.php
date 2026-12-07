<?php

namespace LiquidRazor\DtoApiBundle\DependencyInjection;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('liquidrazor_dto_api');
        $root = $treeBuilder->getRootNode();

        $root
            ->children()
            ->integerNode('normalizer_priority')->defaultValue(10)->min(-255)->max(255)->end()
            ->booleanNode('strict_types')->defaultTrue()->end()
            ->enumNode('operation_id')
            ->info('How OpenAPI operationIds are generated: "route_name" reuses the Symfony route name, "method_path" builds {method}_{path} names safe for LLM tool use')
            ->values(['route_name', 'method_path'])
            ->defaultValue('route_name')
            ->end()
            ->arrayNode('default_responses')
            ->info('Globally applied responses if not explicitly declared')
            ->useAttributeAsKey('status')
            ->arrayPrototype()
            ->children()
            ->scalarNode('class')->isRequired()->end()
            ->scalarNode('description')->defaultNull()->end()
            ->scalarNode('contentType')->defaultNull()->end()
            ->booleanNode('stream')->defaultFalse()->end()
            ->end()
            ->end()
            ->end()
            ->end();


        return $treeBuilder;
    }
}