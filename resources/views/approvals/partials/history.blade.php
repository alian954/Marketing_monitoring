<section class="panel spaced-top" aria-labelledby="approval-versions-title">
    <div class="panel-header">
        <h2 id="approval-versions-title" class="panel-title">版本</h2>
    </div>
    <ol class="task-activity-list panel-body">
        @foreach ($versions as $version)
            <li class="task-activity{{ $version->version === $approval->current_version ? ' is-comment' : '' }}">
                <p class="task-activity-meta">
                    <strong>第 {{ $version->version }} 版</strong>
                    @if ($version->version === $approval->current_version)<span class="badge badge-pending">目前版本</span>@endif
                    <time class="secondary-text" datetime="{{ $version->created_at->toIso8601String() }}">{{ $version->created_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time>
                </p>
                @if ($version->description !== null)
                    <p class="task-description">{{ $version->description }}</p>
                @endif
                @if ($version->asset_url !== null)
                    <p><a href="{{ $version->asset_url }}" target="_blank" rel="noopener noreferrer nofollow">開啟預覽連結</a> <span class="secondary-text">{{ parse_url($version->asset_url, PHP_URL_HOST) }}</span></p>
                @endif
            </li>
        @endforeach
    </ol>
</section>

<section class="panel spaced-top" aria-labelledby="approval-events-title">
    <div class="panel-header">
        <h2 id="approval-events-title" class="panel-title">審核紀錄與留言</h2>
    </div>
    @if ($events->isEmpty())
        <p class="empty-copy panel-body">尚無紀錄。</p>
    @else
        <ol class="task-activity-list panel-body">
            @foreach ($events as $event)
                <li class="task-activity{{ $event->action === 'commented' ? ' is-comment' : '' }}">
                    <p class="task-activity-meta">
                        <strong>{{ $event->actorName() }}</strong>
                        <span>{{ $event->actionLabel() }}（第 {{ $event->version }} 版）</span>
                        <time class="secondary-text" datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->timezone('Asia/Taipei')->format('Y/n/j H:i') }}</time>
                    </p>
                    @if ($event->body !== null)
                        <p class="task-description">{{ $event->body }}</p>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</section>
