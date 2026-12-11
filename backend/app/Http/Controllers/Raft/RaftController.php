<?php

declare(strict_types=1);

namespace App\Http\Controllers\Raft;

use App\Http\Requests\Raft\ListRaftsRequest;
use App\Http\Requests\Raft\StoreRaftRequest;
use App\Http\Requests\Raft\UpdateRaftRequest;
use App\Http\Resources\Raft\RaftOwnerResource;
use App\Models\Raft;
use App\Models\User;
use App\Services\Raft\RaftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class RaftController
{
    public function index(
        ListRaftsRequest $request,
        RaftService $raftService,
    ): AnonymousResourceCollection {
        $user = $this->authenticatedUser($request);

        return RaftOwnerResource::collection(
            $raftService->listOwnedRafts($user, $request->toFilter())
        );
    }

    public function store(
        StoreRaftRequest $request,
        RaftService $raftService,
    ): JsonResponse {
        $user = $this->authenticatedUser($request);
        Gate::forUser($user)->authorize('create', Raft::class);

        $raft = $raftService->createRaft($user, $request->toData());

        return (new RaftOwnerResource($raft))
            ->additional(['message' => __('raft.created')])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(
        Request $request,
        Raft $raft,
        RaftService $raftService,
    ): RaftOwnerResource {
        $user = $this->authenticatedUser($request);
        $raft->loadMissing('farm');
        Gate::forUser($user)->authorize('view', $raft);

        return new RaftOwnerResource($raftService->getRaft($raft));
    }

    public function update(
        UpdateRaftRequest $request,
        Raft $raft,
        RaftService $raftService,
    ): RaftOwnerResource {
        $updated = $raftService->updateRaft($raft, $request->toData());

        return (new RaftOwnerResource($updated))
            ->additional(['message' => __('raft.updated')]);
    }

    public function deactivate(
        Request $request,
        Raft $raft,
        RaftService $raftService,
    ): RaftOwnerResource {
        $user = $this->authenticatedUser($request);
        $raft->loadMissing('farm');
        Gate::forUser($user)->authorize('update', $raft);

        $updated = $raftService->deactivateRaft($raft, $user->id, $request->ip());

        return (new RaftOwnerResource($updated))
            ->additional(['message' => __('raft.deactivated')]);
    }

    public function activate(
        Request $request,
        Raft $raft,
        RaftService $raftService,
    ): RaftOwnerResource {
        $user = $this->authenticatedUser($request);
        $raft->loadMissing('farm');
        Gate::forUser($user)->authorize('update', $raft);

        $updated = $raftService->activateRaft($raft);

        return (new RaftOwnerResource($updated))
            ->additional(['message' => __('raft.activated')]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
