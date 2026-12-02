/**
 * The default player, team and group avatars, drawn as vectors. No third-party images or fonts.
 */
import { circle, path, radial, linear, random } from './shapes.mjs';

/**
 * Draws a shape and its mirror image about the centre line.
 * @param {string} body Value.
 */
const mirror = ( body ) =>
	`<g>${ body }</g><g transform="translate(1024 0) scale(-1 1)">${ body }</g>`;

const embers = ( seed, count, colour, top = 120, bottom = 900 ) => {
	const next = random( seed );
	return Array.from( { length: count }, () =>
		circle(
			90 + next() * 844,
			top + next() * ( bottom - top ),
			2 + next() * 5,
			colour,
			`opacity="${ ( 0.25 + next() * 0.65 ).toFixed( 2 ) }"`
		)
	).join( '' );
};

const glow = ( id, blur ) =>
	`<filter id="${ id }" x="-100%" y="-100%" width="300%" height="300%"><feGaussianBlur stdDeviation="${ blur }"/></filter>`;

/** A hooded adventurer: no face, so it suits anyone. */
export function player() {
	const hood =
		'M512 112C372 130 276 246 256 408C242 520 214 600 168 668C236 668 282 690 316 730L420 800L512 842L604 800L708 730C742 690 788 668 856 668C810 600 782 520 768 408C748 246 652 130 512 112Z';
	const opening =
		'M512 250C418 270 354 352 350 456C346 560 396 650 512 726C628 650 678 560 674 456C670 352 606 270 512 250Z';
	const cloak =
		'M-20 1044L40 876C92 770 192 716 316 696L512 790L708 696C832 716 932 770 984 876L1044 1044Z';

	return `<defs>
		${ radial( 'sky', 0.5, 0.36, 0.8, [
			[ 0, '#2f6f9f' ],
			[ 0.45, '#17365f' ],
			[ 1, '#070d1f' ],
		] ) }
		${ linear(
			'hood',
			[
				[ 0, '#2c5d78' ],
				[ 0.55, '#1b3c55' ],
				[ 1, '#0e2135' ],
			],
			0.7,
			1
		) }
		${ linear( 'cloak', [
			[ 0, '#234a64' ],
			[ 1, '#0a1828' ],
		] ) }
		${ radial( 'void', 0.5, 0.62, 0.62, [
			[ 0, '#1b1d33' ],
			[ 0.6, '#0a0b16' ],
			[ 1, '#030308' ],
		] ) }
		${ linear(
			'steel',
			[
				[ 0, '#e8f2fb' ],
				[ 0.5, '#8ea6bf' ],
				[ 1, '#43586f' ],
			],
			1,
			1
		) }
		${ linear( 'gold', [
			[ 0, '#ffe29a' ],
			[ 1, '#b9772a' ],
		] ) }
		${ linear( 'scarf', [
			[ 0, '#d9485a' ],
			[ 1, '#7a1f38' ],
		] ) }
		${ glow( 'soft', 22 ) }${ glow( 'wide', 60 ) }
		<clipPath id="hoodclip"><path d="${ hood }"/></clipPath>
	</defs>
	<rect width="1024" height="1024" fill="url(#sky)"/>
	${ circle( 512, 390, 330, '#5fd0ff', 'opacity="0.2" filter="url(#wide)"' ) }
	${ circle( 512, 400, 356, 'none', 'stroke="#8fdcff" stroke-width="3" opacity="0.28"' ) }
	${ circle( 512, 400, 388, 'none', 'stroke="#8fdcff" stroke-width="2" stroke-dasharray="3 22" opacity="0.4"' ) }
	${ embers( 7, 46, '#9be4ff' ) }

	<g transform="translate(-78 40) rotate(32 760 600)">
		${ path( 'M730 330h60v420h-60z', 'url(#steel)' ) }
		${ path( 'M668 330h184l-14 40H682z', 'url(#gold)' ) }
		${ path( 'M738 196h44v136h-44z', '#5a3426' ) }
		${ path( 'M738 222l44 18v14l-44-18zM738 264l44 18v14l-44-18z', '#8a5538' ) }
		${ circle( 760, 180, 34, 'url(#gold)' ) }${ circle( 760, 180, 13, '#6fe3ff' ) }
	</g>

	${ path( cloak, 'url(#cloak)' ) }
	${ path( hood, 'url(#hood)' ) }
	<g clip-path="url(#hoodclip)">
		${ path( 'M512 112C650 132 748 246 768 408C782 520 810 600 856 668L720 720C760 560 750 330 512 112Z', '#0b1d30', 'opacity="0.55"' ) }
		${ path( 'M512 130C436 170 358 262 332 396C312 500 306 600 340 704L300 690C268 560 272 420 300 330C340 214 420 146 512 130Z', '#4c8aa6', 'opacity="0.5"' ) }
	</g>
	${ path( 'M512 214C394 236 316 336 312 462C308 586 372 690 512 776C652 690 716 586 712 462C708 336 630 236 512 214Z', '#10283c' ) }
	${ path( opening, 'url(#void)' ) }
	${ path( 'M512 250C418 270 354 352 350 456C348 500 356 540 372 576C372 440 420 332 512 300C604 332 652 440 652 576C668 540 676 500 674 456C670 352 606 270 512 250Z', '#02030a', 'opacity="0.7"' ) }

	${ mirror(
		path( 'M418 458l70 14-14 24-46-8z', '#7ff2ff', 'filter="url(#soft)"' ) +
			path( 'M418 458l70 14-14 24-46-8z', '#d8fdff' )
	) }

	${ path( 'M330 640C380 700 440 724 512 724C584 724 644 700 694 640L724 706C676 788 604 846 512 862C420 846 348 788 300 706Z', 'url(#scarf)' ) }
	${ path( 'M338 668C400 746 458 764 512 764C566 764 624 746 686 668L692 696C634 784 570 806 512 806C454 806 390 784 332 696Z', '#5a1530', 'opacity="0.65"' ) }
	${ path( 'M586 820L676 774L722 1030L636 1030Z', 'url(#scarf)' ) }
	${ path( 'M586 820L630 798L668 1030L636 1030Z', '#5a1530', 'opacity="0.55"' ) }

	${ mirror(
		path(
			'M70 862C110 772 204 722 316 712L380 790C296 808 232 872 204 956Z',
			'#6a4632'
		) +
			path(
				'M70 862C110 772 204 722 316 712L338 738C232 752 140 806 100 900Z',
				'#9b6a47'
			) +
			path(
				'M110 936C142 856 214 802 322 786L348 810C250 828 180 888 154 972Z',
				'#4a2f22'
			) +
			circle( 214, 786, 15, 'url(#gold)' ) +
			circle( 150, 840, 11, 'url(#gold)' )
	) }
	${ path( 'M512 838l46 46-46 62-46-62z', 'url(#gold)' ) }
	${ path( 'M512 860l24 25-24 33-24-33z', '#7ff2ff' ) }

	${ path( 'M512 112C372 130 276 246 256 408C242 520 214 600 168 668', 'none', 'stroke="#8fe6ff" stroke-width="9" stroke-linecap="round" opacity="0.85"' ) }
	${ path( 'M512 112C652 130 748 246 768 408C782 520 810 600 856 668', 'none', 'stroke="#ffb27a" stroke-width="7" stroke-linecap="round" opacity="0.75"' ) }
	${ path( 'M40 876C92 770 192 716 316 696', 'none', 'stroke="#8fe6ff" stroke-width="7" opacity="0.6"' ) }
	${ path( 'M984 876C932 770 832 716 708 696', 'none', 'stroke="#ffb27a" stroke-width="6" opacity="0.55"' ) }`;
}

/** A wolf crest, built from flat facets like a sports badge. */
export function team() {
	const shield =
		'M512 74L880 186V520C880 736 730 884 512 962C294 884 144 736 144 520V186Z';
	// One half of the head; the other is its mirror image, shaded darker.
	const half = ( c ) =>
		path(
			'M512 366L420 330L300 176L286 390L236 506L300 520L250 612L350 612L336 690L432 692L512 812Z',
			c.base
		) +
		path( 'M300 176L420 330L332 374L304 300Z', c.light ) +
		path( 'M312 232L392 336L330 362Z', c.inner ) +
		path( 'M286 390L332 374L420 330L400 438L300 520L236 506Z', c.mid ) +
		path( 'M420 330L512 366V470L400 438Z', c.light ) +
		path( 'M236 506L300 520L400 438L382 540L250 612L300 520Z', c.dark ) +
		path( 'M250 612L382 540L350 612ZM336 690L420 600L432 692Z', c.dark ) +
		path( 'M400 438L512 470V620L452 610L382 540Z', c.mid ) +
		path( 'M382 540L452 610L512 730V812L432 692L420 600Z', c.pale ) +
		path( 'M452 610L512 620V730Z', c.light ) +
		path( 'M370 468L474 502L446 534L394 520Z', '#0a1226' ) +
		path( 'M392 482L458 506L438 522L404 512Z', '#ffd54a' ) +
		path( 'M426 494l12 6-8 18-8-6z', '#3a1d00' ) +
		path( 'M356 446L482 490L470 504L390 482Z', c.dark ) +
		path( 'M464 700L512 688V752L486 736Z', '#0a1226' ) +
		path( 'M478 760L512 776V812Z', '#0a1226' ) +
		path( 'M470 748l14 46 16-38z', '#fff' );

	return `<defs>
		${ radial( 'bg', 0.5, 0.42, 0.75, [
			[ 0, '#33408f' ],
			[ 1, '#0b0f2a' ],
		] ) }
		${ linear( 'field', [
			[ 0, '#2a3a86' ],
			[ 1, '#111845' ],
		] ) }
		${ linear(
			'rim',
			[
				[ 0, '#ffe7a3' ],
				[ 0.5, '#e6a93a' ],
				[ 1, '#8c5716' ],
			],
			0.4,
			1
		) }
		${ glow( 'wide', 50 ) }
		<clipPath id="inside"><path d="${ shield }" transform="translate(512 512) scale(0.9) translate(-512 -512)"/></clipPath>
	</defs>
	<rect width="1024" height="1024" fill="url(#bg)"/>
	${ circle( 512, 480, 360, '#7f8cff', 'opacity="0.28" filter="url(#wide)"' ) }
	${ path( shield, 'url(#rim)' ) }
	<g transform="translate(512 512) scale(0.95) translate(-512 -512)">${ path( shield, '#0c1130' ) }</g>
	<g transform="translate(512 512) scale(0.9) translate(-512 -512)">${ path( shield, 'url(#field)' ) }</g>
	<g clip-path="url(#inside)">
		${ path( 'M512 480L40 40H260ZM512 480L430 0H594ZM512 480L764 40H984ZM512 480L1040 340V540ZM512 480L-16 340V540ZM512 480L150 1000H330ZM512 480L694 1000H874Z', '#6d7bf0', 'opacity="0.14"' ) }
		${ path( 'M512 74L880 186V520C880 736 730 884 512 962Z', '#050824', 'opacity="0.3"' ) }
	</g>
	<g transform="translate(512 500) scale(1.04) translate(-512 -500)">
		<g stroke="#070b1f" stroke-width="18" stroke-linejoin="round">${ mirror(
			path(
				'M512 366L420 330L300 176L286 390L236 506L300 520L250 612L350 612L336 690L432 692L512 812Z',
				'#070b1f'
			)
		) }</g>
		${ half( { base: '#b9c6dc', light: '#eef3ff', mid: '#9dadca', dark: '#6f80a4', pale: '#f6f8ff', inner: '#c4506a' } ) }
		<g transform="translate(1024 0) scale(-1 1)">${ half( { base: '#8797b8', light: '#b4c0da', mid: '#6e7fa4', dark: '#4a5880', pale: '#cdd6ea', inner: '#93344f' } ) }</g>
		${ path( 'M478 622Q512 604 546 622L536 658Q512 680 488 658Z', '#0a1226' ) }
		${ path( 'M492 624q20-10 40 0l-6 10q-14-6-28 0z', '#6f80a4' ) }
		${ path( 'M512 668v34', 'none', 'stroke="#0a1226" stroke-width="10"' ) }
	</g>
	${ mirror( path( 'M300 246l16 34 36 5-26 25 6 36-32-17-32 17 6-36-26-25 36-5z', 'url(#rim)', 'transform="translate(-76 -56)"' ) ) }`;
}

/** A party round a campfire, for groups. */
export function group() {
	const next = random( 19 );
	const stars = Array.from( { length: 90 }, () =>
		circle(
			next() * 1024,
			next() * 520,
			1 + next() * 3,
			'#fff',
			`opacity="${ ( 0.2 + next() * 0.7 ).toFixed( 2 ) }"`
		)
	).join( '' );
	const pines = ( base, colour, step, height, seed ) => {
		const r = random( seed );
		let out = '';
		for ( let x = -20; x < 1060; x += step ) {
			const h = height * ( 0.6 + r() * 0.8 );
			const y = base + r() * 24;
			out += path(
				`M${ x } ${ y - h }L${ x + step * 0.7 } ${ y }H${ x - step * 0.7 }Z`,
				colour
			);
		}
		return out + path( `M0 ${ base + 12 }H1024V1024H0Z`, colour );
	};
	const rim =
		'stroke="#ffab4d" stroke-width="7" stroke-linejoin="round" paint-order="stroke"';
	const body = '#150f22';

	return `<defs>
		${ linear( 'night', [
			[ 0, '#101a45' ],
			[ 0.55, '#3b2f6e' ],
			[ 1, '#a8527a' ],
		] ) }
		${ radial( 'fire', 0.5, 0.5, 0.5, [
			[ 0, '#ffd27a', 0.9 ],
			[ 0.45, '#ff8a3d', 0.4 ],
			[ 1, '#ff8a3d', 0 ],
		] ) }
		${ linear( 'flame', [
			[ 0, '#ff5a36' ],
			[ 1, '#ffb02e' ],
		] ) }
		${ glow( 'wide', 34 ) }
	</defs>
	<rect width="1024" height="1024" fill="url(#night)"/>
	${ stars }
	${ circle( 700, 232, 92, '#ffe9c4', 'opacity="0.35" filter="url(#wide)"' ) }
	${ circle( 700, 232, 68, '#fff1d6' ) }${ circle( 676, 214, 14, '#ecd9b8' ) }${ circle( 724, 258, 9, '#ecd9b8' ) }
	${ path( 'M0 600L190 420L300 520L470 340L660 540L790 440L1024 620V1024H0Z', '#4a3470' ) }
	${ path( 'M470 340L544 418L505 410L478 440L452 405L420 392Z', '#cdbbe8' ) }
	${ pines( 640, '#2b2050', 76, 150, 3 ) }
	${ pines( 716, '#1d1638', 108, 170, 5 ) }
	${ path( 'M0 756Q512 690 1024 756V1024H0Z', '#241931' ) }
	<ellipse cx="512" cy="800" rx="430" ry="240" fill="url(#fire)"/>

	<g>
		${ path( 'M170 836C176 720 206 652 268 640C330 648 366 720 380 840Z', body, rim ) }
		${ circle( 274, 600, 62, body, rim ) }
		${ path( 'M168 590L372 566L300 530L262 366L228 540Z', body, rim ) }
		${ path( 'M386 850L418 470', 'none', 'stroke="#150f22" stroke-width="22" stroke-linecap="round"' ) }
		${ circle( 420, 450, 44, '#7ff2ff', 'opacity="0.7" filter="url(#wide)"' ) }${ circle( 420, 452, 20, '#d8fdff' ) }
	</g>
	<g>
		${ path( 'M652 842C656 732 694 660 760 650C830 660 866 738 858 842Z', body, rim ) }
		${ path( 'M704 566C704 514 730 484 760 484C792 484 818 514 818 566V640H704Z', body, rim ) }
		${ path( 'M714 566H810', 'none', 'stroke="#ffab4d" stroke-width="10"' ) }
		${ path( 'M760 484C752 430 790 408 836 420C800 436 794 458 796 492Z', '#d9485a' ) }
		${ path( 'M820 690L912 674V770Q900 824 862 844Q822 818 816 766Z', body, rim ) }
		${ path( 'M866 712l30 40-30 52-30-52z', '#ffab4d' ) }
	</g>
	${ circle( 512, 760, 120, '#ff9a3d', 'opacity="0.7" filter="url(#wide)"' ) }
	${ path( 'M512 568C548 636 624 668 604 752C592 804 556 826 512 826C466 826 426 802 420 750C414 690 458 670 468 626C494 646 498 668 496 690C522 660 530 616 512 568Z', 'url(#flame)' ) }
	${ path( 'M516 668C540 712 576 730 564 774C556 806 536 818 512 818C484 818 462 800 462 770C462 734 490 724 496 700C512 716 512 730 508 744C524 724 528 694 516 668Z', '#ffd23f' ) }
	${ path( 'M512 742C528 764 540 778 534 796Q526 816 512 816Q492 814 490 794C490 774 506 766 512 742Z', '#fff3b8' ) }
	${ path( 'M396 818L612 880M628 818L412 880', 'none', 'stroke="#5a3426" stroke-width="38" stroke-linecap="round"' ) }
	${ path( 'M396 810L612 872M628 810L412 872', 'none', 'stroke="#a9653a" stroke-width="8" stroke-linecap="round" opacity="0.8"' ) }
	${ Array.from(
		{ length: 11 },
		( _, i ) =>
			`<ellipse cx="${ 390 + i * 24 }" cy="${ 884 + Math.sin( ( i / 10 ) * Math.PI ) * 22 }" rx="17" ry="12" fill="#6d5a78"/>`
	).join( '' ) }
	${ embers( 23, 34, '#ffc36b', 360, 760 ).replace( /cx="([\d.]+)"/g, ( m, x ) => `cx="${ 390 + ( Number( x ) - 90 ) * 0.29 }"` ) }`;
}
