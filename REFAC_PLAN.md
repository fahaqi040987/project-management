# REFAC_PLAN.md — Rencana Refactoring Logika Bisnis Berulang

> Basis: Laravel 12 + Filament 4 + Livewire 3. Verifikasi wajib: `./vendor/bin/pint` lalu `./vendor/bin/pest`.

---

## 1. Logika Bisnis yang Berulang

### 1.1 Otorisasi Ticket (creator / assignee / member + super_admin bypass)

Tripel kondisi yang sama disalin 3 tempat + varian query:

| Lokasi | Bentuk |
|---|---|
| `app/Policies/TicketPolicy.php:20-32,39-50,98-110` | `permission → super_admin → created_by ‖ assignees ‖ project.members` (view/update/replicate); delete/restore/forceDelete pakai creator-only |
| `app/Filament/Pages/ProjectBoard.php:432-479` | `canViewTicket()`, `canEditTicket()`, `canManageTicket()` — 3 method privat nyaris identik (duplikat TicketPolicy, TIDAK memanggil policy) |
| `app/Filament/Resources/Tickets/Pages/ViewTicket.php:151` | kondisi super_admin/creator/assignee inline |
| `app/Filament/Resources/Tickets/TicketResource.php:45-62` | `getEloquentQuery()` — kondisi sama dalam bentuk `whereHas/orWhere` |
| `app/Policies/TicketCommentPolicy.php:20-30` | varian: `ticketComment->ticket->project->members` |

Risiko: perubahan aturan akses harus diedit di 4+ tempat; ProjectBoard bisa drift dari policy (bug keamanan senyap).

### 1.2 Cek super_admin — disalin 15+ lokasi

Dua varian salinan:

```php
// Varian A (aman/paranoid) — widgets, ProjectTimeline page/widget, ProjectResource:222
$user && (
    (method_exists($user, 'hasRole') && $user->hasRole('super_admin')) ||
    (isset($user->role) && $user->role === 'super_admin')
);
// Varian B (langsung) — policies, ProjectBoard, ListNotifications, dst.
$user->hasRole('super_admin');   // kadang hasRole(['super_admin'])
```

Lokasi varian A (identik, copy-paste penuh): `StatsOverview:21-24`, `RecentActivityTable:24-27`, `TicketsPerProjectChart:19`, `MonthlyTicketTrendChart:19`, `UserStatisticsChart:16-19`, `ProjectTimeline` widget `:20,59,89`, `ProjectTimeline` page `:40-43,117-120`, `ProjectResource:222`.
Lokasi varian B: 7 file Policies, `ProjectBoard`, `EpicsOverview`, `TicketTimeline`, `UserContributions`, `ListNotifications`, `NotificationResource`, `ViewTicket`, `ViewProject`, `TicketResource`, `ImportTicketsAction`, `DownloadTicketTemplateAction`, `ExportTicketsAction` (via ProjectBoard).

### 1.3 Boilerplate Policy (7 policy, ~60 method)

Pola identik tiap method per-record: `if (! $authUser->can('x_y')) return false; if (hasRole super_admin) return true; return <ownership>;`.
Lokasi: `TicketPolicy`, `ProjectPolicy`, `TicketCommentPolicy`, `TicketPriorityPolicy`, `NotificationPolicy`, `RolePolicy`, `UserPolicy`.

### 1.4 Cek keanggotaan project

`$project->members()->where('users.id', $userId)->exists()` disalin: `ProjectPolicy` (6×), `ProjectBoard:84,358`, `TicketCommentPolicy:29`, `TicketsImport:153`.

### 1.5 Kalkulasi progres/status — TIDAK KONSISTEN

- `app/Models/Project.php:95-110` `getProgressPercentageAttribute()` — benar: pakai flag `ticket_statuses.is_completed`.
- `app/Filament/Pages/EpicsOverview.php:149-159` `getEpicStats()` — hard-code nama status: `['Done','Completed','Closed']`, `['In Progress','Review']`, `['To Do','Open','New']`.
- `app/Filament/Widgets/StatsOverview.php:103-117` — raw `DB::table('tickets')->join('ticket_users')` (5× join sama) + hard-code `['Completed','Done','Closed']`.
- Bug semantik: project dgn status selesai bernama "Selesai"/"Finished"/"Resolved" dihitung TIDAK selesai oleh EpicsOverview/StatsOverview, tapi dihitung selesai oleh Project. Sumber kebenaran (`is_completed`) sudah ada, hanya tidak dipakai.
- `app/Filament/Pages/ProjectTimeline.php:64-89` + `app/Filament/Widgets/ProjectTimeline.php` — kalkulasi overdue / near-deadline / progress berbasis tanggal, terpisah dari `Project::getRemainingDaysAttribute`.

### 1.6 Filter project/user

- Query daftar project ter-pin disalin 4×: `ProjectBoard:63-74`, `EpicsOverview:61-72`, `TicketTimeline:48-59` (semua `orderByRaw('pinned_date IS NULL')->orderBy('pinned_date','desc')->orderBy('name')` dengan cabang super_admin).
- `getFilteredProjectsProperty()` (search nama/prefix, case-insensitive) disalin 3×: `ProjectBoard:96-106`, `EpicsOverview:75-85`, `TicketTimeline:75+`.
- Scope "project milikku": `whereHas('project.members'/'members', users.id)` disalin: `RecentActivityTable:51-55`, `UserStatisticsChart:44-46`, `ProjectTimeline` page `:45-49,122-126` + widget, `TicketResource:50-58`, `UserContributions:44-52`, `ListNotifications:20-45`.
- `ProjectBoard::loadProjectUsers()` (`184-205`) — daftar user penugasan untuk filter, logika flatMap N+1-ish.

### 1.7 Manajemen notifikasi

- `app/Services/NotificationService.php` — `notifyCommentAdded`/`notifyCommentUpdated` hanya beda `type`/`title`/`message`; payload `Notification::create([...])` sama disalin 4× (termasuk `notifyProjectAssignment`/`notifyProjectRemoval`).
- Query notifikasi milik user disalin 4× di `ListNotifications:28-43` + `NotificationResource:86,113`.
- `app/Livewire/TicketCommentForm.php` + `app/Models/TicketComment.php:20-25` memanggil service via `app()` (service location, bukan injection).

### 1.8 `canView()` widget — 6× identik

`StatsOverview`, `RecentActivityTable`, `TicketsPerProjectChart`, `MonthlyTicketTrendChart`, `UserStatisticsChart`, `ProjectTimeline` — semua duplikat blok super_admin + `widget_` permission (`:13-34` masing-masing).

### 1.9 Peta warna status → badge

Match nama status → warna Filament disalin: `RecentActivityTable:83-90`, `Users/TicketsRelationManager:62`, `Projects/TicketsRelationManager:158`. Akan rusak jika nama status custom per project.

---

## 2. Usulan Service / Action Baru

### 2.1 `app/Services/TicketAccessService.php`

Pusat tunggal otorisasi ticket. Policy + Pages + Resource query semua delegasi ke sini.

```php
class TicketAccessService
{
    // Pintu masuk tunggal; $ability: view|update|delete|restore|forceDelete|replicate
    public function authorize(User $user, Ticket $ticket, string $ability): bool;

    // True bila super_admin (permission string tetap diverifikasi caller/policy)
    public function superAdminBypasses(User $user): bool;

    // Kepemilikan: creator saja (delete/restore/forceDelete)
    public function isCreator(Ticket $ticket, User $user): bool;

    // Partisipasi: creator ATAU assignee (update/replicate)
    public function isParticipant(Ticket $ticket, User $user): bool;

    // Partisipasi penuh: creator ATAU assignee ATAU member project (view)
    public function isProjectStakeholder(Ticket $ticket, User $user): bool;

    // Scope query builder (menggantikan TicketResource::getEloquentQuery manual)
    public function scopeVisibleTo(Builder $query, User $user): Builder;
    // impl: whereHas(assignees) -> orWhere(created_by) -> orWhereHas(project.members)
}
```

### 2.2 `app/Services/ProjectAccessService.php`

```php
class ProjectAccessService
{
    public function isMember(Project $project, User $user): bool;
    public function canAccess(User $user, Project $project): bool; // member || super_admin

    // Query semua project yang terlihat user (super_admin = semua)
    public function scopeAccessible(Builder $query, User $user): Builder;

    // Daftar project terurut pin (menggantikan 4x copy di Pages)
    public function accessibleForUser(User $user): Collection;
    // impl: scopeAccessible + orderByRaw('pinned_date IS NULL') -> orderBy('pinned_date','desc') -> orderBy('name')

    // Filter koleksi by search (nama/prefix) — menggantikan 3x getFilteredProjectsProperty
    public function filterBySearch(Collection $projects, string $term): Collection;
}
```

### 2.3 `User::isSuperAdmin(): bool` + `app/Support/Concerns/InteractsWithSuperAdminRole.php`

```php
// app/Models/User.php
public function isSuperAdmin(): bool
{
    return $this->hasRole('super_admin');
}
```

Trait untuk widget (menggantikan 6× copy `canView()`):

```php
// app/Filament/Widgets/Concerns/HasShieldedVisibility.php
trait HasShieldedVisibility
{
    public static function canView(): bool
    {
        $user = auth()->user();
        return $user?->isSuperAdmin()
            ?? false
            ?: ($user?->can('widget_' . class_basename(static::class)) ?? false);
    }
}
```

### 2.4 `app/Services/ProjectProgressService.php`

Sumber kebenaran tunggal progres — selalu pakai `is_completed`, bukan nama status.

```php
class ProjectProgressService
{
    // Persentase (0-100), presisi 1 desimal; 0.0 jika tanpa ticket
    public function percentage(Project $project): float;

    // Statistik epic: total/completed/in_progress/todo/progress_percentage
    // Klasifikasi via TicketStatus, BUKAN nama:
    //   completed    => status->is_completed
    //   in_progress  => status non-komplit paling akhir (sort_order terbesar < completed)
    //   todo         => sisanya
    public function epicStats(Epic $epic): array;

    // Bucket tunggal untuk ticket
    public function bucket(Ticket $ticket): string; // 'completed'|'in_progress'|'todo'

    // Overdue/deadline utk Gantt (ProjectTimeline page & widget share)
    public function timelineStatus(Project $project): array;
    // return ['status' => 'Overdue|Nearly Complete|Approaching Deadline|In Progress',
    //         'color' => '#ef4444'|..., 'is_overdue' => bool, 'progress' => 0..1]

    // Warna badge dari TicketStatus->color; fallback map nama default
    public function badgeColor(TicketStatus $status): string;
}
```

### 2.5 `app/Services/UserStatsService.php` (opsional, Phase terakhir)

Menggantikan 5 raw-join di `StatsOverview`:

```php
class UserStatsService
{
    public function assignedTicketsCount(User $user): int;
    public function overdueTicketsCount(User $user): int;      // pakai is_completed, bukan nama
    public function completedThisWeekCount(User $user): int;   // idem
    public function projectIds(User $user): array;
    public function teamMembersCount(User $user): int;
}
```

### 2.6 `NotificationService` — refactor internal (bukan service baru)

```php
// Factory payload tunggal (menggantikan 4x Notification::create([...]) copy)
private function persist(int $userId, string $type, string $title, string $message, array $data): Notification;

// Tetap: getUsersToNotifyForComment() — sudah benar diletakkan di service
```

Panggilan dari `TicketComment` model pindah ke Listener `app/Listeners/NotifyTicketComment*` (sudah ada pola Listener untuk assignment) atau minimal constructor-injection di Livewire `TicketCommentForm`.

---

## 3. Langkah-Langkah Refactoring

> Prinsip: setiap fase = 1 commit, perilaku eksternal TIDAK berubah (kecuali 1.5 yang memperbaiki bug konsistensi). Tests jalan hijau tiap akhir fase.

### Phase 0 — Karakterisasi (baseline tests)

Sebelum sentuh kode, kunci perilaku saat ini dengan test baru:

- `tests/Feature/Policy/TicketPolicyTest.php` — akses view/update/delete untuk: super_admin, creator, assignee, project-member, outsider.
- `tests/Feature/Policy/ProjectPolicyTest.php` — member vs non-member vs super_admin.
- `tests/Unit/ProjectProgressTest.php` — progress percentage (0 ticket, sebagian, semua).
- `tests/Feature/ProjectBoardAccessTest.php` — mount `project_id` milik orang lain → 403; non-member → filter.

Gunakan factory + `DatabaseSeeder` roles. Jalankan: `./vendor/bin/pest`.

### Phase 1 — `User::isSuperAdmin()` + trait widget

1. Tambah `app/Models/User.php::isSuperAdmin()`.
2. Buat `app/Filament/Widgets/Concerns/HasShieldedVisibility.php`.
3. Ganti blok `canView()` di 6 widget (`StatsOverview`, `RecentActivityTable`, `TicketsPerProjectChart`, `MonthlyTicketTrendChart`, `UserStatisticsChart`, `ProjectTimeline`) dengan `use HasShieldedVisibility, HasWidgetShield;` + hapus method.
4. Ganti semua varian A (paranoid `method_exists`) dan `hasRole(['super_admin'])` → `isSuperAdmin()`:
   - `ProjectTimeline` page `:40-43,117-120`, `ProjectResource:222`, `ProjectBoard:63,83,391,442,462,476`, `ViewTicket:64,110,151`, `TicketResource:49,74,280,379`, `ListNotifications:20,27`, `NotificationResource`, `ImportTicketsAction:39`, `DownloadTicketTemplateAction:30`, `EpicsOverview:61`, `TicketTimeline:48`, `UserContributions:44`.
   - Biarkan `hasRole('super_admin')` di Policies untuk Phase 2.

**Migrasi:** search-replace bertahap per file; commit per grup (widgets → resources → pages).

### Phase 2 — `TicketAccessService` + `ProjectAccessService`

1. Buat kedua service (`app/Services/`), lengkap dengan PHPDoc.
2. Policies delegasi:
   - `TicketPolicy`: view → `isProjectStakeholder`; update/replicate → `isParticipant`; delete/restore/forceDelete → `isCreator`. Permission-check + super_admin tetap di policy (baris awal method), ownership ke service.
   - `ProjectPolicy` + `TicketCommentPolicy`: member check → `ProjectAccessService::isMember()`.
3. `ProjectBoard.php`: hapus `canViewTicket/canEditTicket/canManageTicket` (`:432-479`) → ganti pemanggil:
   ```php
   $this->canManageTicket($ticket)  // :270
   // menjadi:
   auth()->user()->can('update', $ticket);   // lewat Gate → TicketPolicy
   ```
   Pemanggil: `moveTicket:270`, `editTicket:328`. Cek `mount:83-86` → `$project->members()` → `ProjectAccessService::canAccess()` + `abort(403)`.
4. `TicketResource::getEloquentQuery()` (`:45-62`) → `app(TicketAccessService::class)->scopeVisibleTo($query, auth()->user())`.
5. `ViewTicket:151` → `auth()->user()->can('update', $record)`.
6. `TicketsImport:153` → `ProjectAccessService::isMember()`.

**Migrasi:** perilaku harus identik dengan test Phase 0 — test adalah acceptance gate.

### Phase 3 — `ProjectProgressService` (perbaiki inkonsistensi status)

1. Buat service. `Project::getProgressPercentageAttribute()` (`:95-110`) delegasi → `app(ProjectProgressService::class)->percentage($this)`.
2. `EpicsOverview::getEpicStats()` (`:134-168`) → `app(ProjectProgressService::class)->epicStats($epic)`. **Perilaku berubah dengan sengaja**: klasifikasi via `is_completed`/`sort_order`, bukan nama. Project tanpa status is_completed → semua ticket masuk bucket `todo`.
3. `StatsOverview::getUserStats()` (`:82-121`): `whereNotIn('ticket_statuses.name', [...])` → `where('ticket_statuses.is_completed', false)`; idem completed. Raw join boleh tetap sementara, tapi filter status lewat flag. (Alternatif penuh: `UserStatsService` Phase 5.)
4. `ProjectTimeline` page `getGanttData()` (`:54-108`) + widget → `timelineStatus()`.
5. Badge color: `RecentActivityTable:83-90`, `Users/TicketsRelationManager:62`, `Projects/TicketsRelationManager:158` → `badgeColor($status)` (pakai kolom `color` status per-project; fallback map nama lama untuk status default seeder).

**Migrasi:** update `tests/Unit/ProjectProgressTest.php` — tambahkan kasus status bernama non-standar (mis. "Selesai" + `is_completed=true`) untuk membuktikan klasifikasi baru.

### Phase 4 — Query project ter-pin + search + `NotificationService::persist`

1. Buat atau isi `ProjectAccessService::accessibleForUser()` + `filterBySearch()`.
2. Ganti duplikat:
   - `ProjectBoard::mount:63-74` → `accessibleForUser()`.
   - `EpicsOverview::loadAvailableProjects:57-73` → idem.
   - `TicketTimeline::mount:48-59` → idem.
   - `getFilteredProjectsProperty` di 3 page → delegasi `filterBySearch()` (method computed tetap ada, badannya 1 baris).
3. `NotificationService`: ekstrak `persist()`; `notifyCommentAdded/Updated/ProjectAssignment/ProjectRemoval` jadi 3-5 baris + array payload. Perilaku DB identik.
4. `ListNotifications:28-43`: ganti 4× `where('user_id', auth()->id())` → `Notification::forUser(auth()->id())` scope baru di model (`scopeForUser`).
5. (Opsional) `ProjectBoard::loadProjectUsers()` → `ProjectAccessService`/`User` scope agar tidak N+1: `User::whereHas('assignedTickets', fn($q) => $q->where('tickets.project_id', $projectId))`.

### Phase 5 — `UserStatsService` + injeksi dependency notifikasi

1. Pindahkan raw query `StatsOverview` ke `UserStatsService`; widget hanya menyusun `Stat::make()`.
2. `app/Models/TicketComment.php:20-25` (booted memanggil `app(NotificationService::class)`) → pindah ke Listener `app/Listeners/NotifyTicketCommentAdded.php` + `NotifyTicketCommentUpdated.php` terdaftar di `EventServiceProvider`, mengikuti pola `SendProjectAssignmentNotification`. (Jika tidak mau pindah event, minimal ganti `app()` → constructor injection di `TicketCommentForm` Livewire.)

### Phase 6 — Cleanup & verifikasi penuh

1. `grep` sisa duplikat:
   ```bash
   rg "pinned_date IS NULL" app --count          # target: 1 (di service)
   rg "hasRole\('super_admin'\)" app/Policies    # boleh: hanya di policy
   rg "method_exists\(.*hasRole" app             # target: 0
   rg "Completed.*Done.*Closed" app              # target: 0 (fallback map di 1 tempat)
   ```
2. `./vendor/bin/pint --dirty`.
3. `./vendor/bin/pest`.
4. Smoke manual: login sebagai super_admin & member biasa → ProjectBoard, Epics, Timeline, Notifications, Stats widget.

---

## 4. Rencana Pengetesan

| Test | Lokasi | Cakupan |
|---|---|---|
| TicketPolicyTest | `tests/Feature/Policy/` | super_admin/creator/assignee/member/outsider × view/update/delete |
| ProjectPolicyTest | `tests/Feature/Policy/` | member/non-member/super_admin |
| TicketAccessServiceTest | `tests/Unit/` | scope query + isParticipant/isStakeholder |
| ProjectAccessServiceTest | `tests/Unit/` | accessibleForUser, filterBySearch, isMember |
| ProjectProgressTest | `tests/Unit/` | percentage, epicStats, status non-standar, overdue/timelineStatus |
| NotificationServiceTest | `tests/Unit/` | persist dipanggil, recipient resolution (creator/assignee/commenter, actor dikecualikan, unique) |
| ProjectBoardAccessTest | `tests/Feature/` | 403 non-member, moveTicket permission, getEloquentQuery scope |
| Regresi | `tests/Feature/` existing | `IdorProtectionTest`, `ExternalAccessSecurityTest`, `ExternalDashboardSecurityTest` tetap hijau (guard anti-regresi otorisasi) |

Setup: `RefreshDatabase`, factory `User` + project + ticket + status (dengan `is_completed` true/false), role dari `RoleSeeder`. Follow project style: Pest, `declare(strict_types=1)`, tanpa komentar.

## 5. Urutan Prioritas

1. **Phase 0+2** (otorisasi) — risiko keamanan tertinggi, duplikat terparah.
2. **Phase 3** (progres/status) — bug konsistensi nyata.
3. **Phase 1, 4** — dedup mekanis, murah.
4. **Phase 5, 6** — polish.
