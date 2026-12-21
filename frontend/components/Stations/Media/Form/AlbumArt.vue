<template>
    <div class="row g-3">
        <div class="col-md-4">
            <img
                :src="albumArtSrc"
                class="rounded img-fluid"
                alt="Album Art"
            >

            <div class="block-buttons mt-2">
                <button
                    type="button"
                    class="btn btn-link btn-block btn-danger"
                    @click="deleteArt"
                >
                    {{ $gettext('Delete Album Art') }}
                </button>
            </div>
        </div>
        <div class="col-md-8">
            <form-group id="edit_form_art">
                <template #label>
                    {{ $gettext('Replace Album Cover Art') }}
                </template>

                <template #default="{id}">
                    <form-file
                        :id="id"
                        accept="image/*"
                        @uploaded="uploaded"
                    />
                </template>
            </form-group>

            <div class="d-flex flex-wrap gap-2 mt-2">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-primary"
                    :disabled="searching || (!props.title && !props.artist)"
                    @click="searchArt"
                >
                    {{ searching ? $gettext('Buscando...') : $gettext('Buscar capa online') }}
                </button>
            </div>

            <div v-if="results.length" class="mcast-art-results mt-2">
                <button
                    v-for="item in results"
                    :key="item.url"
                    type="button"
                    class="mcast-art-result"
                    :title="`${item.artist} — ${item.title}`"
                    @click="applyArt(item.url)"
                >
                    <img :src="item.thumb" alt="" loading="lazy" referrerpolicy="no-referrer">
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.mcast-art-results {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.mcast-art-result {
    padding: 0;
    width: 56px;
    height: 56px;
    border: 1px solid var(--mc-border);
    border-radius: 6px;
    overflow: hidden;
    background: transparent;
    cursor: pointer;
}
.mcast-art-result:hover {
    border-color: var(--mc-primary);
}
.mcast-art-result img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
</style>

<script setup lang="ts">
import { ref, toRef, watch } from "vue";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useTranslate } from "~/vendor/gettext.ts";
import FormFile from "~/components/Form/FormFile.vue";
import FormGroup from "~/components/Form/FormGroup.vue";
import { useAxios } from "~/vendor/axios";

const props = defineProps<{
    albumArtUrl: string;
    title?: string | null;
    artist?: string | null;
}>();

const albumArtSrc = ref(props.albumArtUrl);
const reloadArt = () => {
    albumArtSrc.value = `${props.albumArtUrl}?${Math.floor(Date.now() / 1000)}`;
};
watch(toRef(props, "albumArtUrl"), reloadArt);

const { axios } = useAxios();
const { getStationApiUrl } = useApiRouter();
const { $gettext } = useTranslate();
const searchUrl = getStationApiUrl("/files/search-art");
const searching = ref(false);
const results = ref<Array<{ url: string; thumb: string; title: string; artist: string }>>([]);

const searchArt = async () => {
    const q = `${props.artist ?? ""} ${props.title ?? ""}`.trim();
    if ("" === q) return;
    searching.value = true;
    try {
        const { data } = await axios.get<{ results?: typeof results.value }>(searchUrl.value, {
            params: { q, artist: props.artist, title: props.title },
        });
        results.value = data?.results ?? [];
    } catch {
        results.value = [];
    } finally {
        searching.value = false;
    }
};

const applyArt = async (url: string) => {
    try {
        await axios.post(props.albumArtUrl, { art_url: url });
        results.value = [];
        reloadArt();
    } catch {
        // Keep current art on failure.
    }
};

const uploaded = (file: File | null) => {
    if (null === file) {
        return;
    }

    const formData = new FormData();
    formData.append("art", file);

    void axios.post(props.albumArtUrl, formData).finally(() => {
        reloadArt();
    });
};

const deleteArt = () => {
    void axios.delete(props.albumArtUrl).finally(() => {
        reloadArt();
    });
};
</script>
