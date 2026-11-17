<div class="form-group">
    <label for="date_from">From date</label>
    <input id="date_from" name="date_from" type="date" value="{{ request('date_from') }}" class="input">
    @error('date_from')<p class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
</div>
<div class="form-group">
    <label for="date_to">To date</label>
    <input id="date_to" name="date_to" type="date" value="{{ request('date_to') }}" min="{{ request('date_from') }}" class="input">
    @error('date_to')<p class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
</div>
