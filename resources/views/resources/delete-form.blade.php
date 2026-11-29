<form method="POST" action="{{ route('resources.destroy', $resource) }}" onsubmit="return confirm('Delete this room or facility permanently? This cannot be undone. Rooms with booking history cannot be deleted.')">
    @csrf
    @method('DELETE')
    <button type="submit" class="button button-danger" aria-label="Delete {{ $resource->name }}"><x-icon name="trash" /> Delete</button>
</form>
