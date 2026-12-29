{{-- Inside of a .tb-avatar circle: the user's profile picture, or their initials when they have none. Needs $faceUser (User). --}}
@if($faceUser->photo_path)<img src="{{ asset('storage/' . $faceUser->photo_path) }}" alt="">@else{{ $faceUser->initials }}@endif
