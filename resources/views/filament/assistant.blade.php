{{-- The assistant (App\Filament\Pages\AssistantPage): the user's chats on the left, the open one on
     the right. While a question is being answered, Alpine calls step() until $working turns false
     (one call to Claude per step). Styles: public/css/majestic-admin.css, "Assistant" (.mg-ai…). --}}
<x-filament-panels::page>
    <div
        class="mg-ai"
        x-data="{
            running: false,
            async run() {
                if (this.running) return;
                this.running = true;
                try {
                    while ($wire.working) {
                        await $wire.step();
                        if ($wire.working && $wire.busy) await new Promise((done) => setTimeout(done, 1000));
                    }
                } finally {
                    this.running = false;
                }
            },
        }"
        x-init="if ($wire.working) run()"
        x-on:assistant-working.window="run()"
    >
        <aside class="mg-card mg-ai-chats">
            <x-filament::button wire:click="newChat" icon="heroicon-m-plus" color="gray" size="sm" class="mg-ai-new">
                New chat
            </x-filament::button>
            <nav>
                @forelse ($chats as $chat)
                    <div wire:key="chat-{{ $chat->id }}" @class(['mg-ai-chat', 'is-on' => $conversation?->id === $chat->id])>
                        <button type="button" wire:click="open({{ $chat->id }})" class="mg-ai-chat-open">
                            <span>{{ $chat->title }}</span>
                            <small>{{ $chat->updated_at?->diffForHumans() }}</small>
                        </button>
                        <x-filament::icon-button
                            icon="heroicon-m-trash"
                            color="gray"
                            size="sm"
                            label="Delete chat"
                            class="mg-ai-chat-delete"
                            wire:click="deleteChat({{ $chat->id }})"
                            wire:confirm="Delete this chat? It can't be brought back."
                        />
                    </div>
                @empty
                    <p class="mg-ai-none">Your chats will show here. Only you can see them.</p>
                @endforelse
            </nav>
            @if ($chats->isNotEmpty())
                <button type="button" class="mg-ai-clear" wire:click="deleteAllChats"
                    wire:confirm="Delete all your chats? They can't be brought back.">
                    Delete all chats
                </button>
            @endif
        </aside>

        <section class="mg-card mg-ai-main">
            <div class="mg-ai-log"
                x-init="const down = () => $el.scrollTop = $el.scrollHeight; down(); document.fonts?.ready.then(down); new MutationObserver(down).observe($el, { childList: true, subtree: true })">
                @if ($transcript === [] && ! $working)
                    <div class="mg-ai-welcome">
                        <x-filament::icon icon="heroicon-o-sparkles" />
                        <h3>What would you like to know?</h3>
                        <p>I look up the platform's totals for you: GGR and RTP, bets, wallet reconciliation, game settings and the audit log. I can't see single players or bets, and I can't change anything.</p>
                        <div class="mg-ai-suggestions">
                            @foreach ($suggestions as $suggestion)
                                <button type="button" wire:click="ask(@js($suggestion))">{{ $suggestion }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @foreach ($transcript as $i => $item)
                    @switch($item['type'])
                        @case('question')
                            <div class="mg-ai-q" wire:key="t-{{ $i }}"><p>{{ $item['text'] }}</p></div>
                            @break
                        @case('lookups')
                            <ul class="mg-ai-lookups" wire:key="t-{{ $i }}">
                                @foreach ($item['lookups'] as $lookup)
                                    <li @class(['is-error' => $lookup['error']])>
                                        <x-filament::icon :icon="$lookup['error'] ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-magnifying-glass'" />
                                        {{ $lookup['label'] }}
                                    </li>
                                @endforeach
                            </ul>
                            @break
                        @case('answer')
                            <div class="mg-ai-a" wire:key="t-{{ $i }}">
                                @if ($item['html'] !== '')
                                    <div class="mg-ai-md">{!! $item['html'] !!}</div>
                                @endif
                                @if ($item['note'])
                                    <p class="mg-ai-note">{{ $item['note'] }}</p>
                                @endif
                            </div>
                            @break
                    @endswitch
                @endforeach

                @if ($working)
                    <div class="mg-ai-thinking" wire:key="thinking"><i></i><i></i><i></i> Thinking…</div>
                @elseif ($conversation?->status === \App\Domain\Assistant\Models\Conversation::FAILED)
                    <div class="mg-ai-failed" wire:key="failed">
                        <x-filament::icon icon="heroicon-m-exclamation-circle" />
                        <p>{{ $conversation->error }}</p>
                        <x-filament::button wire:click="retry" size="xs" color="gray">Try again</x-filament::button>
                    </div>
                @endif
            </div>

            <form class="mg-ai-compose" wire:submit="send">
                <textarea
                    wire:model="question"
                    rows="2"
                    maxlength="{{ config('assistant.max_question_length', 2000) }}"
                    placeholder="Ask about GGR, RTP, bets, the wallet, games… (Enter to send, Shift+Enter for a new line)"
                    x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.send() }"
                    @disabled($working)
                ></textarea>
                <x-filament::button type="submit" icon="heroicon-m-paper-airplane" :disabled="$working">Send</x-filament::button>
            </form>
            <p class="mg-ai-fine">
                Only totals are sent to {{ $sentTo }}: never a player or a single bet. Please don't type players' names, ids or other personal details.
                @if ($remaining !== null)
                    {{ $remaining }} {{ \Illuminate\Support\Str::plural('question', $remaining) }} left today.
                @endif
            </p>
        </section>
    </div>
</x-filament-panels::page>
