<span class="im-pill im-{{ $impact->tone($score) }}" @if(isset($live)) data-impact-pill="{{ $live }}" @endif>{{ $impact->formatScore($score) }}</span>
