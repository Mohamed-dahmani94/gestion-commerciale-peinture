<template>
    <component :is="composant" :size="size" :stroke-width="1.75" aria-hidden="true" class="shrink-0" />
</template>

<script setup>
// Jeu d'icônes unique de l'application (Lucide) : un nom métier -> une icône.
import { computed } from 'vue';
import {
    LayoutDashboard, FlaskConical, ScanLine, Truck, PackagePlus, PaintBucket, Boxes, Tags, ClipboardList, FileText, Undo2, Users,
    Wallet, Building2, Settings, KeyRound, BarChart3, RefreshCw, LogOut, Languages, Menu, X, ChevronLeft, ChevronRight,
    Plus, Search, AlertTriangle, Ban, Clock, PackageX, TrendingUp, TrendingDown, Minus, Printer, Wifi, WifiOff, CircleCheck,
    ArrowRight, ArrowLeft, Package, Factory, Receipt, Coins, Percent, Weight, Calendar, MoreHorizontal, Phone, MapPin, Download,
    Pencil, Paperclip, Filter, CalendarDays, GripVertical, Layers, Warehouse,
} from 'lucide-vue-next';

const ICONES = {
    accueil: LayoutDashboard, scan: ScanLine, tournee: Truck, reception: PackagePlus, conditionnement: PaintBucket, stock: Boxes,
    lots: Tags, commandes: ClipboardList, bl: FileText, retours: Undo2, clients: Users, encaissement: Wallet, entreprise: Building2,
    parametres: Settings, utilisateurs: KeyRound, stats: BarChart3, sync: RefreshCw, sortie: LogOut, langue: Languages, menu: Menu,
    fermer: X, precedent: ChevronLeft, suivant: ChevronRight, plus: Plus, recherche: Search, alerte: AlertTriangle, bloque: Ban,
    horloge: Clock, rupture: PackageX, hausse: TrendingUp, baisse: TrendingDown, stable: Minus, imprimer: Printer, enligne: Wifi,
    horsligne: WifiOff, ok: CircleCheck, fleche: ArrowRight, retour: ArrowLeft, colis: Package, usine: Factory, facture: Receipt,
    argent: Coins, pourcent: Percent, poids: Weight, calendrier: Calendar, plusieurs: MoreHorizontal, telephone: Phone, lieu: MapPin,
    telecharger: Download, fabrication: FlaskConical, modifier: Pencil, piece: Paperclip, filtre: Filter, planning: CalendarDays,
    deplacer: GripVertical, colisage: Layers, depot: Warehouse,
};

const props = defineProps({ nom: { type: String, required: true }, size: { type: [Number, String], default: 20 } });
const composant = computed(() => ICONES[props.nom] ?? Package);
</script>
