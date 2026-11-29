<script>
  import { FRUITS } from '../lib/game.js';
  let { id, size = 44, label = false } = $props();
</script>

<!-- 그림은 lib/game.js 의 고정 문자열 -->
<svg class="fruit" width={size} height={size} viewBox="0 0 64 64" role={label ? 'img' : undefined}
  aria-label={label ? `${FRUITS[id].name} 열매` : undefined} aria-hidden={label ? undefined : 'true'}>{@html FRUITS[id].svg}</svg>
