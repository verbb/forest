<script setup>
import { onMounted } from 'vue';
import { useRouter } from 'vitepress';

// Local preview entry only; published documentation begins at Installation & Setup.
const router = useRouter();
onMounted(() => router.go('/get-started/installation-setup'));
</script>
