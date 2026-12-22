<template>
    <div class="d-flex flex-column gap-4">
        <section
            class="card"
            role="region"
            aria-labelledby="hdr_custom_assets"
        >
            <div class="card-body">
                <div class="mb-3 pb-2 border-bottom" style="border-color: var(--mc-border) !important;">
                    <h2
                        id="hdr_custom_assets"
                        class="h6 fw-bold mb-1"
                    >
                        {{ $gettext('Station Images') }}
                    </h2>
                    <p class="small text-body-secondary mb-0">
                        {{ $gettext('Customize the background and default cover art shown on the Public Player when a track has no artwork of its own.') }}
                    </p>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <custom-asset-form
                            id="asset_background"
                            :api-url="backgroundApiUrl"
                            :caption="$gettext('Public Page Background')"
                            :hint="$gettext('Recommended: 1920×1080 px (JPG, PNG, or WebP)')"
                        />
                    </div>
                    <div class="col-md-6">
                        <custom-asset-form
                            id="asset_album_art"
                            :api-url="albumArtApiUrl"
                            :caption="$gettext('Default Album Art')"
                            :hint="$gettext('Recommended: 800×800 px (1:1 square format)')"
                        />
                    </div>
                </div>
            </div>
        </section>

        <branding-form :profile-edit-url="profileEditUrl" />
    </div>
</template>

<script setup lang="ts">
import CustomAssetForm from "~/components/Admin/Branding/CustomAssetForm.vue";
import BrandingForm from "~/components/Stations/Branding/BrandingForm.vue";
import { useApiRouter } from "~/functions/useApiRouter.ts";

const { getStationApiUrl } = useApiRouter();
const profileEditUrl = getStationApiUrl("/profile/edit");
const backgroundApiUrl = getStationApiUrl("/custom_assets/background");
const albumArtApiUrl = getStationApiUrl("/custom_assets/album_art");
</script>

