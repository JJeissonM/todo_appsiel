<div class="form-group">
    <label for="{{ $colorId }}">{{ $colorLabel }}</label>
    <input type="hidden" name="{{ $colorName }}" value="">
    <input type="color" id="{{ $colorId }}" onchange="selectColor(event)" class="form-control"
        name="{{ $colorName }}" value="{{ $colorValue ?: '#ffffff' }}" @if(!$colorValue) disabled @endif>
    <label style="font-weight:normal;margin-top:8px">
        <input type="checkbox" class="cms-no-color" data-color-input="{{ $colorId }}" @if(!$colorValue) checked @endif>
        Sin color @if($colorName === 'color') (heredar texto) @endif
    </label>
</div>
