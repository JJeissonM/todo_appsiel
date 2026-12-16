<?php $children = $navigation->menus->where('parent_id', $menu->id)->where('estado', 'ACTIVO'); ?>
@if(count($children))
<details class="hotel-nav-group"><summary>{{ $menu->titulo }}</summary><div>
    @if($themeService->link($menu->enlace) && $menu->enlace !== '#')<a href="{{ $themeService->link($menu->enlace) }}">{{ $menu->titulo }}</a>@endif
    @foreach($children as $child)
        @if($themeService->link($child->enlace))<a href="{{ $themeService->link($child->enlace) }}">{{ $child->titulo }}</a>@endif
    @endforeach
</div></details>
@elseif($themeService->link($menu->enlace))
<a href="{{ $themeService->link($menu->enlace) }}" @if($themeService->link($menu->enlace) === url()->current()) aria-current="page" @endif>{{ $menu->titulo }}</a>
@endif
