@props(['name', 'size' => null, 'directional' => false, 'label' => null])
{{-- The drawings of the whole house (components/k/icon.blade.php). `directional` turns with the reading. --}}
@php($attributes = $attributes->class(['lk-icon', 'is-directional' => $directional]))
@php($attributes = $size ? $attributes->merge(['style' => "width:{$size}px;height:{$size}px"]) : $attributes)
<x-k.icon :name="$name" :size="$size ?? 20" :label="$label" :attributes="$attributes" />
