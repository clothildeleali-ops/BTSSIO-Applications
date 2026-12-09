<?php
/**
 * Illustration décorative de la bannière d'accueil (dessin SVG original, sans image externe) :
 * un trajet en pointillés jusqu'à un repère, une fiche de frais validée et une pièce en euros.
 * aria-hidden : purement décoratif, ignoré par les lecteurs d'écran.
 */
?>
<svg class="banniere-illustration" viewBox="0 0 340 230" aria-hidden="true" focusable="false">
    <!-- Formes de fond -->
    <circle cx="250" cy="105" r="95" fill="#ffffff" opacity=".08"/>
    <circle cx="300" cy="40" r="34" fill="#ffffff" opacity=".06"/>

    <!-- Trajet du visiteur : pointillés jusqu'au repère -->
    <path d="M18 205 C 70 205, 70 150, 120 150 S 170 190, 205 160" fill="none" stroke="#ffffff" stroke-opacity=".55" stroke-width="3" stroke-dasharray="2 9" stroke-linecap="round"/>
    <circle cx="18" cy="205" r="6" fill="#ffffff" opacity=".8"/>
    <path d="M58 118c0-11 9-19 19-19s19 8 19 19c0 14-19 32-19 32s-19-18-19-32z" fill="#f5b942"/>
    <circle cx="77" cy="118" r="7" fill="#1b335e"/>

    <!-- Fiche de frais -->
    <g transform="rotate(-6 240 110)">
        <rect x="170" y="28" width="140" height="170" rx="12" fill="#ffffff"/>
        <rect x="170" y="28" width="140" height="34" rx="12" fill="#eaf1fb"/>
        <rect x="170" y="50" width="140" height="12" fill="#eaf1fb"/>
        <rect x="186" y="40" width="62" height="9" rx="4.5" fill="#3267ae"/>
        <!-- Lignes de frais : code + libellé + montant -->
        <g fill="#e3e6ec">
            <rect x="186" y="78" width="22" height="9" rx="3" fill="#eaf1fb"/><rect x="214" y="78" width="50" height="9" rx="4.5"/><rect x="274" y="78" width="22" height="9" rx="4.5"/>
            <rect x="186" y="98" width="22" height="9" rx="3" fill="#eaf1fb"/><rect x="214" y="98" width="40" height="9" rx="4.5"/><rect x="274" y="98" width="22" height="9" rx="4.5"/>
            <rect x="186" y="118" width="22" height="9" rx="3" fill="#eaf1fb"/><rect x="214" y="118" width="56" height="9" rx="4.5"/><rect x="274" y="118" width="22" height="9" rx="4.5"/>
        </g>
        <line x1="186" y1="142" x2="296" y2="142" stroke="#e3e6ec" stroke-width="2"/>
        <rect x="186" y="154" width="38" height="10" rx="5" fill="#8a93a3"/>
        <rect x="254" y="152" width="42" height="14" rx="7" fill="#1b335e"/>
    </g>

    <!-- Pastille « validée » -->
    <circle cx="300" cy="186" r="22" fill="#18794e"/>
    <path d="M290 186l7 7 13-14" fill="none" stroke="#ffffff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>

    <!-- Pièce en euros -->
    <circle cx="150" cy="58" r="26" fill="#f5b942"/>
    <circle cx="150" cy="58" r="20" fill="none" stroke="#ffffff" stroke-opacity=".6" stroke-width="2"/>
    <text x="150" y="67" text-anchor="middle" font-family="Source Sans 3, sans-serif" font-size="26" font-weight="700" fill="#1b335e">€</text>
</svg>
