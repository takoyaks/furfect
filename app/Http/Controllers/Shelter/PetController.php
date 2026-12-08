<?php

namespace App\Http\Controllers\Shelter;

use App\Http\Controllers\Controller;
use App\Models\Pet;
use App\Models\PetPhoto;
use App\Models\Shelter;
use App\Services\CloudinaryService;
use App\Services\DssMatchingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PetController extends Controller
{
    /**
     * Display a listing of pets for shelter management.
     */
    public function index(Request $request): Response
    {
        $query = Pet::with(['photos', 'shelter'])->latest()->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('breed', 'like', "%{$search}%")
                    ->orWhere('tag_number', 'like', "%{$search}%")
                    ->orWhere('microchip_number', 'like', "%{$search}%")
                    ->orWhere('housing_area', 'like', "%{$search}%");
            });
        }

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $pets = $query->paginate($perPage)->withQueryString();

        return Inertia::render('shelter/pets/index', [
            'pets' => $pets,
            'filters' => array_merge($request->only(['status', 'search']), ['per_page' => (string) $perPage]),
        ]);
    }

    /**
     * Show the form for creating a new pet.
     */
    public function create(): Response
    {
        $shelters = Shelter::where('status', 'active')->get();

        return Inertia::render('shelter/pets/create', [
            'shelters' => $shelters,
        ]);
    }

    /**
     * Store a newly created pet in storage.
     */
    public function store(Request $request, CloudinaryService $cloudinary, DssMatchingService $dssService): RedirectResponse
    {
        $validated = $request->validate([
            'shelter_id' => ['required', 'exists:shelters,id'],
            'name' => ['required', 'string', 'max:255'],
            'species' => ['required', 'string', 'in:dog,cat'],
            'breed' => ['nullable', 'string', 'max:255'],
            'tag_number' => ['nullable', 'string', 'max:100'],
            'microchip_number' => ['nullable', 'string', 'max:100'],
            'age_years' => ['required', 'integer', 'min:0', 'max:30'],
            'gender' => ['required', 'string', 'in:male,female'],
            'size' => ['required', 'string', 'in:small,medium,large'],
            'coat_color' => ['nullable', 'string', 'in:black,white,brown,mixed,golden,other'],
            'health_status' => ['nullable', 'string', 'max:255'],
            'temperament' => ['nullable', 'array'],
            'temperament.*' => ['string'],
            'energy_level' => ['required', 'string', 'in:low,moderate,high,very_active'],
            'maintenance_level' => ['nullable', 'string', 'in:low,medium,high'],
            'requires_experience' => ['required', 'boolean'],
            'requires_yard' => ['required', 'boolean'],
            'requires_no_children' => ['required', 'boolean'],
            'requires_no_other_pets' => ['required', 'boolean'],
            'housing_compatible' => ['required', 'array'],
            'housing_compatible.*' => ['string', 'in:house_with_yard,apartment,condo,house_no_yard,rented_room,rural'],
            'housing_area' => ['nullable', 'string', 'max:255'],
            'housing_notes' => ['nullable', 'string', 'max:1000'],
            'intake_date' => ['nullable', 'date'],
            'adoption_fee' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['image', 'max:4096'], // max 4MB
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:51200'], // max 50MB
            'video_thumbnail' => ['nullable', 'image', 'max:4096'],
            'video_duration' => ['nullable', 'integer', 'min:1', 'max:300'],
        ]);

        $validated['adoption_fee'] = $validated['adoption_fee'] ?? 0;

        $pet = Pet::create(array_merge($validated, [
            'status' => 'available',
            'listed_at' => now(),
        ]));

        $sortOrder = 0;

        // Process photos
        if ($request->hasFile('photos')) {
            $isPrimary = true;

            foreach ($request->file('photos') as $file) {
                if ($cloudinary->isConfigured()) {
                    $upload = $cloudinary->upload($file, 'pets');
                    $photoPath = $upload['secure_url'];
                } else {
                    $path = $file->store('pets', 'public');
                    $photoPath = Storage::url($path);
                }

                PetPhoto::create([
                    'pet_id' => $pet->id,
                    'photo_path' => $photoPath,
                    'media_type' => 'image',
                    'is_primary' => $isPrimary,
                    'sort_order' => $sortOrder++,
                ]);

                $isPrimary = false; // only the first photo is primary
            }
        }

        // Process video
        if ($request->hasFile('video')) {
            $videoFile = $request->file('video');
            $thumbnailPath = null;

            if ($request->hasFile('video_thumbnail')) {
                if ($cloudinary->isConfigured()) {
                    $thumbUpload = $cloudinary->upload($request->file('video_thumbnail'), 'pets/thumbnails');
                    $thumbnailPath = $thumbUpload['secure_url'];
                } else {
                    $tPath = $request->file('video_thumbnail')->store('pets/thumbnails', 'public');
                    $thumbnailPath = Storage::url($tPath);
                }
            }

            if ($cloudinary->isConfigured()) {
                $upload = $cloudinary->uploadVideo($videoFile, 'pets/videos');
                $videoPath = $cloudinary->getOptimizedVideoUrl($upload['secure_url']);
                if (! $thumbnailPath) {
                    $thumbnailPath = $cloudinary->getVideoPosterUrl($upload['secure_url']);
                }
            } else {
                $path = $videoFile->store('pets/videos', 'public');
                $videoPath = Storage::url($path);
                if (! $thumbnailPath) {
                    $thumbnailPath = '/placeholder-pet.png';
                }
            }

            PetPhoto::create([
                'pet_id' => $pet->id,
                'photo_path' => $thumbnailPath,
                'media_type' => 'video',
                'video_path' => $videoPath,
                'thumbnail_path' => $thumbnailPath,
                'duration_seconds' => $request->input('video_duration'),
                'is_primary' => false,
                'sort_order' => $sortOrder++,
            ]);
        }

        // Compute & persist DSS match scores and alert qualified adopters
        $dssService->computeMatchesForPet($pet, notifyAdopters: true);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Pet listing created successfully!'),
        ]);

        return to_route('shelter.pets.index');
    }

    /**
     * Show the form for editing the specified pet.
     */
    public function edit(int $id): Response
    {
        $pet = Pet::with('photos')->findOrFail($id);
        $shelters = Shelter::where('status', 'active')->get();

        return Inertia::render('shelter/pets/edit', [
            'pet' => $pet,
            'shelters' => $shelters,
        ]);
    }

    /**
     * Update the specified pet in storage.
     */
    public function update(Request $request, int $id, CloudinaryService $cloudinary, DssMatchingService $dssService): RedirectResponse
    {
        $pet = Pet::findOrFail($id);

        $validated = $request->validate([
            'shelter_id' => ['required', 'exists:shelters,id'],
            'name' => ['required', 'string', 'max:255'],
            'species' => ['required', 'string', 'in:dog,cat'],
            'breed' => ['nullable', 'string', 'max:255'],
            'tag_number' => ['nullable', 'string', 'max:100'],
            'microchip_number' => ['nullable', 'string', 'max:100'],
            'age_years' => ['required', 'integer', 'min:0', 'max:30'],
            'gender' => ['required', 'string', 'in:male,female'],
            'size' => ['required', 'string', 'in:small,medium,large'],
            'coat_color' => ['nullable', 'string', 'in:black,white,brown,mixed,golden,other'],
            'health_status' => ['nullable', 'string', 'max:255'],
            'temperament' => ['nullable', 'array'],
            'temperament.*' => ['string'],
            'energy_level' => ['required', 'string', 'in:low,moderate,high,very_active'],
            'maintenance_level' => ['nullable', 'string', 'in:low,medium,high'],
            'requires_experience' => ['required', 'boolean'],
            'requires_yard' => ['required', 'boolean'],
            'requires_no_children' => ['required', 'boolean'],
            'requires_no_other_pets' => ['required', 'boolean'],
            'housing_compatible' => ['required', 'array'],
            'housing_compatible.*' => ['string', 'in:house_with_yard,apartment,condo,house_no_yard,rented_room,rural'],
            'housing_area' => ['nullable', 'string', 'max:255'],
            'housing_notes' => ['nullable', 'string', 'max:1000'],
            'intake_date' => ['nullable', 'date'],
            'adoption_fee' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'status' => ['required', 'string', 'in:available,adopted,archived'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['image', 'max:4096'],
            'deleted_photo_ids' => ['nullable', 'array'],
            'deleted_photo_ids.*' => ['integer'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:51200'],
            'video_thumbnail' => ['nullable', 'image', 'max:4096'],
            'video_duration' => ['nullable', 'integer', 'min:1', 'max:300'],
            'delete_video' => ['nullable', 'boolean'],
        ]);

        $validated['adoption_fee'] = $validated['adoption_fee'] ?? 0;

        $pet->update($validated);

        // Process deleted existing photos / media
        if (! empty($validated['deleted_photo_ids'])) {
            $toDelete = PetPhoto::where('pet_id', $pet->id)
                ->whereIn('id', $validated['deleted_photo_ids'])
                ->get();

            foreach ($toDelete as $photoItem) {
                $photoItem->delete();
            }

            // Reassign primary photo if previous primary was removed
            $hasPrimary = $pet->photos()->where('is_primary', true)->exists();
            if (! $hasPrimary) {
                $firstPhoto = $pet->photos()->where('media_type', '!=', 'video')->first() ?? $pet->photos()->first();
                if ($firstPhoto) {
                    $firstPhoto->update(['is_primary' => true]);
                }
            }
        }

        // Process explicit video deletion
        if ($request->boolean('delete_video')) {
            $existingVideos = PetPhoto::where('pet_id', $pet->id)->where('media_type', 'video')->get();
            foreach ($existingVideos as $vid) {
                $vid->delete();
            }
        }

        // Process new photos
        if ($request->hasFile('photos')) {
            $sortOrder = ($pet->photos()->max('sort_order') ?? 0) + 1;
            $hasPrimary = $pet->photos()->where('is_primary', true)->exists();

            foreach ($request->file('photos') as $file) {
                if ($cloudinary->isConfigured()) {
                    $upload = $cloudinary->upload($file, 'pets');
                    $photoPath = $upload['secure_url'];
                } else {
                    $path = $file->store('pets', 'public');
                    $photoPath = Storage::url($path);
                }

                PetPhoto::create([
                    'pet_id' => $pet->id,
                    'photo_path' => $photoPath,
                    'media_type' => 'image',
                    'is_primary' => ! $hasPrimary,
                    'sort_order' => $sortOrder++,
                ]);

                $hasPrimary = true;
            }
        }

        // Process new video (replaces existing video)
        if ($request->hasFile('video')) {
            // Delete existing video first
            $existingVideos = PetPhoto::where('pet_id', $pet->id)->where('media_type', 'video')->get();
            foreach ($existingVideos as $vid) {
                $vid->delete();
            }

            $videoFile = $request->file('video');
            $thumbnailPath = null;

            if ($request->hasFile('video_thumbnail')) {
                if ($cloudinary->isConfigured()) {
                    $thumbUpload = $cloudinary->upload($request->file('video_thumbnail'), 'pets/thumbnails');
                    $thumbnailPath = $thumbUpload['secure_url'];
                } else {
                    $tPath = $request->file('video_thumbnail')->store('pets/thumbnails', 'public');
                    $thumbnailPath = Storage::url($tPath);
                }
            }

            if ($cloudinary->isConfigured()) {
                $upload = $cloudinary->uploadVideo($videoFile, 'pets/videos');
                $videoPath = $cloudinary->getOptimizedVideoUrl($upload['secure_url']);
                if (! $thumbnailPath) {
                    $thumbnailPath = $cloudinary->getVideoPosterUrl($upload['secure_url']);
                }
            } else {
                $path = $videoFile->store('pets/videos', 'public');
                $videoPath = Storage::url($path);
                if (! $thumbnailPath) {
                    $thumbnailPath = '/placeholder-pet.png';
                }
            }

            $sortOrder = ($pet->photos()->max('sort_order') ?? 0) + 1;

            PetPhoto::create([
                'pet_id' => $pet->id,
                'photo_path' => $thumbnailPath,
                'media_type' => 'video',
                'video_path' => $videoPath,
                'thumbnail_path' => $thumbnailPath,
                'duration_seconds' => $request->input('video_duration'),
                'is_primary' => false,
                'sort_order' => $sortOrder,
            ]);
        }

        if ($pet->status === 'available') {
            $dssService->computeMatchesForPet($pet, notifyAdopters: true);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Pet listing updated successfully!'),
        ]);

        return to_route('shelter.pets.index');
    }

    /**
     * Archive or permanently delete the specified pet.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $pet = Pet::findOrFail($id);

        if ($request->input('action') === 'delete' || $request->boolean('force_delete')) {
            $pet->delete();

            Inertia::flash('toast', [
                'type' => 'success',
                'message' => __('Pet listing permanently deleted.'),
            ]);
        } else {
            $pet->update(['status' => 'archived']);

            Inertia::flash('toast', [
                'type' => 'info',
                'message' => __('Pet listing archived successfully.'),
            ]);
        }

        return to_route('shelter.pets.index');
    }
}
