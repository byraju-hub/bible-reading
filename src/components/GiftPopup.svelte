<script>
  import { post } from '../lib/api.js';
  import { toast, refreshGame } from '../lib/state.svelte.js';
  import { FRUITS, MESSAGES } from '../lib/game.js';
  import Buddy from './Buddy.svelte';
  import Fruit from './Fruit.svelte';
  import Modal from './Modal.svelte';

  let { gift, onnext } = $props();
  let busy = $state(false);

  async function close(thank) {
    busy = true;
    try {
      await post('/gift/seen', { id: gift.id, thank });
      if (thank) toast('고마운 마음을 전했어요.');
      refreshGame();
    } catch (e) {
      toast(e.message);
    } finally {
      busy = false;
      onnext(gift.id);
    }
  }
</script>

<Modal label="선물이 도착했어요" onclose={() => close(false)} tone="rosy">
  <div class="pop-body">
    <Buddy mood="love" size={180} />
    <h2>선물이 도착했어요</h2>
    <p class="lead">{gift.name ? `${gift.name} 님이 보냈어요` : '선물을 받았어요'}</p>
    <div class="reward tall">
      <Fruit id={gift.fruit} size={96} />
      <div><b>{FRUITS[gift.fruit].name} 열매 {gift.qty}개</b><span>“{MESSAGES[gift.message]}”</span></div>
    </div>
    <button class="gbtn pink" disabled={busy} onclick={() => close(true)}>고마워요 보내기</button>
    <button class="plainlink" disabled={busy} onclick={() => close(false)}>바구니에 담고 닫기</button>
  </div>
</Modal>
