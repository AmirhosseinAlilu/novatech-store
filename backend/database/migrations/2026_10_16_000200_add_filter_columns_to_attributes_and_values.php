<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Filter presentation for the facet endpoint (Phase 5).
 *
 * `is_filterable` already says *whether* an attribute appears in /products/
 * filters; these say *how* it should be drawn:
 *
 *   attributes.filter_type        the control the storefront renders —
 *                                 'checkbox' (the default), 'color' (a swatch
 *                                 grid, which is why values need a hex), or
 *                                 'range' (a numeric slider over the value's
 *                                 numeric form). String, never an ENUM.
 *   attributes.filter_sort_order  where this facet sits in the sidebar, kept
 *                                 separate from sort_order so the admin can
 *                                 reorder the dictionary without reshuffling
 *                                 the filter panel.
 *   attribute_values.color_hex    the swatch colour for a 'color' facet, as
 *                                 "#RRGGBB". Optional even on a color-filtered
 *                                 attribute — a value with no hex degrades to a
 *                                 labelled checkbox on the frontend.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attributes', function (Blueprint $table) {
            $table->string('filter_type', 20)->default('checkbox')->after('is_filterable');
            $table->unsignedInteger('filter_sort_order')->default(0)->after('filter_type');
        });

        Schema::table('attribute_values', function (Blueprint $table) {
            $table->string('color_hex', 7)->nullable()->after('value');
        });
    }

    public function down(): void
    {
        Schema::table('attribute_values', function (Blueprint $table) {
            $table->dropColumn('color_hex');
        });

        Schema::table('attributes', function (Blueprint $table) {
            $table->dropColumn(['filter_type', 'filter_sort_order']);
        });
    }
};
