<?php

/*
 * acmephp - a PHP port of ACME, the crossassembler for 6502 and related CPUs.
 *
 * ACME: Copyright (C) 1998-2026 Marco Baye
 * PHP port: Copyright (C) 2026 Dirk Heilig
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version. See the LICENSE file for details.
 */

declare(strict_types=1);

namespace AcmePhp\Internal;

use AcmePhp\Internal\Value\Num;

/**
 * Port of mnemo.c: opcode tables and addressing mode parsing.
 *
 * The tables are generated from the C source and must not be edited by hand.
 *
 * @internal
 */
final class Mnemonics
{
    /**
     * @readonly
     */
    private Engine $e;
    // indexing
    private const INDEX_NONE = 0;
    private const INDEX_S = 1;
    private const INDEX_X = 2;
    private const INDEX_Y = 3;
    private const INDEX_Z = 4;

    // address mode bits
    private const AMB_IMPLIED = 1;
    private const AMB_IMMEDIATE = 2;
    private const AMB_INDIRECT = 4;
    private const AMB_LONGINDIRECT = 8;
    private const AMB_PREINDEX_SHIFT = 4;
    private const AMB_INDEX_SHIFT = 7;

    private const IMPLIED_ADDRESSING = self::AMB_IMPLIED;
    private const IMMEDIATE_ADDRESSING = self::AMB_IMMEDIATE;
    private const ABSOLUTE_ADDRESSING = 0;
    private const X_INDEXED_ADDRESSING = self::INDEX_X << self::AMB_INDEX_SHIFT;
    private const Y_INDEXED_ADDRESSING = self::INDEX_Y << self::AMB_INDEX_SHIFT;
    private const INDIRECT_ADDRESSING = self::AMB_INDIRECT;
    private const X_INDEXED_INDIRECT_ADDRESSING = (self::INDEX_X << self::AMB_PREINDEX_SHIFT) | self::AMB_INDIRECT;
    private const INDIRECT_Y_INDEXED_ADDRESSING = self::AMB_INDIRECT | (self::INDEX_Y << self::AMB_INDEX_SHIFT);
    private const INDIRECT_Z_INDEXED_ADDRESSING = self::AMB_INDIRECT | (self::INDEX_Z << self::AMB_INDEX_SHIFT);
    private const STACK_INDEXED_INDIRECT_Y_INDEXED_ADDRESSING = (self::INDEX_S << self::AMB_PREINDEX_SHIFT) | self::AMB_INDIRECT | (self::INDEX_Y << self::AMB_INDEX_SHIFT);
    private const STACK_INDEXED_ADDRESSING = self::INDEX_S << self::AMB_INDEX_SHIFT;
    private const LONG_INDIRECT_ADDRESSING = self::AMB_LONGINDIRECT;
    private const LONG_INDIRECT_Y_INDEXED_ADDRESSING = self::AMB_LONGINDIRECT | (self::INDEX_Y << self::AMB_INDEX_SHIFT);
    private const LONG_INDIRECT_Z_INDEXED_ADDRESSING = self::AMB_LONGINDIRECT | (self::INDEX_Z << self::AMB_INDEX_SHIFT);

    private const MAYBE_1 = Num::FORCES_8;
    private const MAYBE_2 = Num::FORCES_16;
    private const MAYBE_3 = Num::FORCES_24;

    // groups
    private const GROUP_ACCU = 0;
    private const GROUP_MISC = 1;
    private const GROUP_ALLJUMPS = 2;
    private const GROUP_IMPLIEDONLY = 3;
    private const GROUP_IMMEDIATEONLY = 4;
    private const GROUP_RELATIVE8 = 5;
    private const GROUP_BITBRANCH = 6;
    private const GROUP_REL16_2 = 7;
    private const GROUP_REL16_3 = 8;
    private const GROUP_REL8OR16 = 9;
    private const GROUP_BOTHMOVES = 10;
    private const GROUP_ZPONLY = 11;
    private const GROUP_PREFIX = 12;

    // flags in tree values
    private const CODEMASK = 0x0FF;
    private const IM_FORCE8 = 0x000;
    private const IM_FORCE16 = 0x100;
    private const IM_ACCU_LENGTH = 0x200;
    private const IM_REGS_LENGTH = 0x300;
    private const IMMASK = 0x300;
    private const PREFIX_NEGNEG = 0x400;
    private const LI_PREFIX_NOP = 0x800;
    private const FLAGSMASK = 0xF00;

    private const ILLEGAL_COMBINATION = 'CPU does not support this addressing mode for this mnemonic.';
    private const OVERSIZED_ADDRMODE = 'Using oversized addressing mode.';

    /** mnemonic set name => trees to check in order, and allowed keyword lengths */
    private const CPU_TREES = [
        '6502' => [[3], ['6502']],
        'nmos6502' => [[3], ['6502undoc1', 'UNDOC2', '6502']],
        'c64dtv2' => [[3], ['c64dtv2', '6502undoc1', '6502']],
        '65c02' => [[3], ['65c02', '6502']],
        'r65c02' => [[3, 4], ['65c02', '6502', 'bitmanips']],
        'w65c02' => [[3, 4], ['65c02', '6502', 'bitmanips', 'stp_wai']],
        '65ce02' => [[3, 4], ['65ce02', '65c02', '6502', 'bitmanips', 'aug']],
        '4502' => [[3, 4], ['65ce02', '65c02', '6502', 'bitmanips', 'map_eom']],
        'm65' => [[3, 4], ['m65', '65ce02', '65c02', '6502', 'bitmanips', 'map_eom']],
        '65816' => [[3], ['65816', '65c02', '6502', 'stp_wai']],
    ];

    private const IDX_ORA = 0;
    private const IDXcORA = 1;
    private const IDX16ORA = 2;
    private const IDXeORA = 3;
    private const IDXmORA = 4;
    private const IDXmORQ = 5;
    private const IDX_AND = 6;
    private const IDXcAND = 7;
    private const IDX16AND = 8;
    private const IDXeAND = 9;
    private const IDXmAND = 10;
    private const IDXmANDQ = 11;
    private const IDX_EOR = 12;
    private const IDXcEOR = 13;
    private const IDX16EOR = 14;
    private const IDXeEOR = 15;
    private const IDXmEOR = 16;
    private const IDXmEORQ = 17;
    private const IDX_ADC = 18;
    private const IDXcADC = 19;
    private const IDX16ADC = 20;
    private const IDXeADC = 21;
    private const IDXmADC = 22;
    private const IDXmADCQ = 23;
    private const IDX_STA = 24;
    private const IDXcSTA = 25;
    private const IDX16STA = 26;
    private const IDXeSTA = 27;
    private const IDXmSTA = 28;
    private const IDXmSTQ = 29;
    private const IDX_LDA = 30;
    private const IDXcLDA = 31;
    private const IDX16LDA = 32;
    private const IDXeLDA = 33;
    private const IDXmLDA = 34;
    private const IDXmLDQ = 35;
    private const IDX_CMP = 36;
    private const IDXcCMP = 37;
    private const IDX16CMP = 38;
    private const IDXeCMP = 39;
    private const IDXmCMP = 40;
    private const IDXmCPQ = 41;
    private const IDX_SBC = 42;
    private const IDXcSBC = 43;
    private const IDX16SBC = 44;
    private const IDXeSBC = 45;
    private const IDXmSBC = 46;
    private const IDXmSBCQ = 47;
    private const IDX16PEI = 48;
    private const IDXuSLO = 49;
    private const IDXuRLA = 50;
    private const IDXuSRE = 51;
    private const IDXuRRA = 52;
    private const IDXuSAX = 53;
    private const IDXuLAX = 54;
    private const IDXuDCP = 55;
    private const IDXuISC = 56;
    private const IDXuSHA = 57;

    private const IDX_ASL = 0;
    private const IDX_ROL = 1;
    private const IDX_LSR = 2;
    private const IDX_ROR = 3;
    private const IDX_LDY = 4;
    private const IDX_LDX = 5;
    private const IDX_CPY = 6;
    private const IDX_CPX = 7;
    private const IDX_BIT = 8;
    private const IDXcBIT = 9;
    private const IDXmBITQ = 10;
    private const IDX_STX = 11;
    private const IDXeSTX = 12;
    private const IDX_STY = 13;
    private const IDXeSTY = 14;
    private const IDX_DEC = 15;
    private const IDXcDEC = 16;
    private const IDX_INC = 17;
    private const IDXcINC = 18;
    private const IDXcTSB = 19;
    private const IDXcTRB = 20;
    private const IDXcSTZ = 21;
    private const IDXeASR = 22;
    private const IDXeASW = 23;
    private const IDXeCPZ = 24;
    private const IDXeLDZ = 25;
    private const IDXePHW = 26;
    private const IDXeROW = 27;
    private const IDX16COP = 28;
    private const IDX16PEA = 29;
    private const IDXuNOP = 30;
    private const IDXuDOP = 31;
    private const IDXuTOP = 32;
    private const IDXuLAS = 33;
    private const IDXuTAS = 34;
    private const IDXuSHX = 35;
    private const IDXuSHY = 36;

    private const IDX_JMP = 0;
    private const IDXcJMP = 1;
    private const IDX16JMP = 2;
    private const IDX_JSR = 3;
    private const IDXeJSR = 4;
    private const IDX16JSR = 5;
    private const IDX16JML = 6;
    private const IDX16JSL = 7;

    private const ACCU_IMM = [0x09, 0x09, 0x09, 0x09, 0x09, 0, 0x29, 0x29, 0x29, 0x29, 0x29, 0, 0x49, 0x49, 0x49, 0x49, 0x49, 0, 0x69, 0x69, 0x69, 0x69, 0x69, 0, 0, 0, 0, 0, 0, 0, 0xa9, 0xa9, 0xa9, 0xa9, 0xa9, 0, 0xc9, 0xc9, 0xc9, 0xc9, 0xc9, 0, 0xe9, 0xe9, 0xe9, 0xe9, 0xe9, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    private const ACCU_ABS = [0x0d05, 0x0d05, 0x0f0d05, 0x0d05, 0x0d05, 0x0d05, 0x2d25, 0x2d25, 0x2f2d25, 0x2d25, 0x2d25, 0x2d25, 0x4d45, 0x4d45, 0x4f4d45, 0x4d45, 0x4d45, 0x4d45, 0x6d65, 0x6d65, 0x6f6d65, 0x6d65, 0x6d65, 0x6d65, 0x8d85, 0x8d85, 0x8f8d85, 0x8d85, 0x8d85, 0x8d85, 0xada5, 0xada5, 0xafada5, 0xada5, 0xada5, 0xada5, 0xcdc5, 0xcdc5, 0xcfcdc5, 0xcdc5, 0xcdc5, 0xcdc5, 0xede5, 0xede5, 0xefede5, 0xede5, 0xede5, 0xede5, 0, 0x0f07, 0x2f27, 0x4f47, 0x6f67, 0x8f87, 0xafa7, 0xcfc7, 0xefe7, 0];
    private const ACCU_XABS = [0x1d15, 0x1d15, 0x1f1d15, 0x1d15, 0x1d15, 0, 0x3d35, 0x3d35, 0x3f3d35, 0x3d35, 0x3d35, 0, 0x5d55, 0x5d55, 0x5f5d55, 0x5d55, 0x5d55, 0, 0x7d75, 0x7d75, 0x7f7d75, 0x7d75, 0x7d75, 0, 0x9d95, 0x9d95, 0x9f9d95, 0x9d95, 0x9d95, 0, 0xbdb5, 0xbdb5, 0xbfbdb5, 0xbdb5, 0xbdb5, 0, 0xddd5, 0xddd5, 0xdfddd5, 0xddd5, 0xddd5, 0, 0xfdf5, 0xfdf5, 0xfffdf5, 0xfdf5, 0xfdf5, 0, 0, 0x1f17, 0x3f37, 0x5f57, 0x7f77, 0, 0, 0xdfd7, 0xfff7, 0];
    private const ACCU_YABS = [0x1900, 0x1900, 0x1900, 0x1900, 0x1900, 0, 0x3900, 0x3900, 0x3900, 0x3900, 0x3900, 0, 0x5900, 0x5900, 0x5900, 0x5900, 0x5900, 0, 0x7900, 0x7900, 0x7900, 0x7900, 0x7900, 0, 0x9900, 0x9900, 0x9900, 0x9900, 0x9900, 0, 0xb900, 0xb900, 0xb900, 0xb900, 0xb900, 0, 0xd900, 0xd900, 0xd900, 0xd900, 0xd900, 0, 0xf900, 0xf900, 0xf900, 0xf900, 0xf900, 0, 0, 0x1b00, 0x3b00, 0x5b00, 0x7b00, 0x97, 0xbfb7, 0xdb00, 0xfb00, 0x9f00];
    private const ACCU_XIND8 = [0x01, 0x01, 0x01, 0x01, 0x01, 0, 0x21, 0x21, 0x21, 0x21, 0x21, 0, 0x41, 0x41, 0x41, 0x41, 0x41, 0, 0x61, 0x61, 0x61, 0x61, 0x61, 0, 0x81, 0x81, 0x81, 0x81, 0x81, 0, 0xa1, 0xa1, 0xa1, 0xa1, 0xa1, 0, 0xc1, 0xc1, 0xc1, 0xc1, 0xc1, 0, 0xe1, 0xe1, 0xe1, 0xe1, 0xe1, 0, 0, 0x03, 0x23, 0x43, 0x63, 0x83, 0xa3, 0xc3, 0xe3, 0];
    private const ACCU_INDY8 = [0x11, 0x11, 0x11, 0x11, 0x11, 0, 0x31, 0x31, 0x31, 0x31, 0x31, 0, 0x51, 0x51, 0x51, 0x51, 0x51, 0, 0x71, 0x71, 0x71, 0x71, 0x71, 0, 0x91, 0x91, 0x91, 0x91, 0x91, 0, 0xb1, 0xb1, 0xb1, 0xb1, 0xb1, 0, 0xd1, 0xd1, 0xd1, 0xd1, 0xd1, 0, 0xf1, 0xf1, 0xf1, 0xf1, 0xf1, 0, 0, 0x13, 0x33, 0x53, 0x73, 0, 0xb3, 0xd3, 0xf3, 0x93];
    private const ACCU_IND8 = [0, 0x12, 0x12, 0, 0, 0x12, 0, 0x32, 0x32, 0, 0, 0x32, 0, 0x52, 0x52, 0, 0, 0x52, 0, 0x72, 0x72, 0, 0, 0x72, 0, 0x92, 0x92, 0, 0, 0x92, 0, 0xb2, 0xb2, 0, 0, 0, 0, 0xd2, 0xd2, 0, 0, 0xd2, 0, 0xf2, 0xf2, 0, 0, 0xf2, 0xd4, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    private const ACCU_SABS8 = [0, 0, 0x03, 0, 0, 0, 0, 0, 0x23, 0, 0, 0, 0, 0, 0x43, 0, 0, 0, 0, 0, 0x63, 0, 0, 0, 0, 0, 0x83, 0, 0, 0, 0, 0, 0xa3, 0, 0, 0, 0, 0, 0xc3, 0, 0, 0, 0, 0, 0xe3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    private const ACCU_SINDY8 = [0, 0, 0x13, 0, 0, 0, 0, 0, 0x33, 0, 0, 0, 0, 0, 0x53, 0, 0, 0, 0, 0, 0x73, 0, 0, 0, 0, 0, 0x93, 0x82, 0x82, 0, 0, 0, 0xb3, 0xe2, 0xe2, 0, 0, 0, 0xd3, 0, 0, 0, 0, 0, 0xf3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    private const ACCU_LIND8 = [0, 0, 0x07, 0, 0, 0x12, 0, 0, 0x27, 0, 0, 0x32, 0, 0, 0x47, 0, 0, 0x52, 0, 0, 0x67, 0, 0, 0x72, 0, 0, 0x87, 0, 0, 0x92, 0, 0, 0xa7, 0, 0, 0, 0, 0, 0xc7, 0, 0, 0xd2, 0, 0, 0xe7, 0, 0, 0xf2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    private const ACCU_LINDY8 = [0, 0, 0x17, 0, 0, 0, 0, 0, 0x37, 0, 0, 0, 0, 0, 0x57, 0, 0, 0, 0, 0, 0x77, 0, 0, 0, 0, 0, 0x97, 0, 0, 0, 0, 0, 0xb7, 0, 0, 0, 0, 0, 0xd7, 0, 0, 0, 0, 0, 0xf7, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    private const ACCU_INDZ8 = [0, 0, 0, 0x12, 0x12, 0, 0, 0, 0, 0x32, 0x32, 0, 0, 0, 0, 0x52, 0x52, 0, 0, 0, 0, 0x72, 0x72, 0, 0, 0, 0, 0x92, 0x92, 0, 0, 0, 0, 0xb2, 0xb2, 0xb2, 0, 0, 0, 0xd2, 0xd2, 0, 0, 0, 0, 0xf2, 0xf2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    private const ACCU_LINDZ8 = [0, 0, 0, 0, 0x12, 0, 0, 0, 0, 0, 0x32, 0, 0, 0, 0, 0, 0x52, 0, 0, 0, 0, 0, 0x72, 0, 0, 0, 0, 0, 0x92, 0, 0, 0, 0, 0, 0xb2, 0xb2, 0, 0, 0, 0, 0xd2, 0, 0, 0, 0, 0, 0xf2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    private const MISC_IMPL = [0x0a, 0x2a, 0x4a, 0x6a, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0x3a, 0, 0x1a, 0, 0, 0, 0x43, 0, 0, 0, 0, 0, 0, 0, 0xea, 0x80, 0x0c, 0, 0, 0, 0];
    private const MISC_IMM = [0, 0, 0, 0, 0xa0, 0xa2, 0xc0, 0xe0, 0, 0x89, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0xc2, 0xa3, 0xf4, 0, 0, 0, 0x80, 0x80, 0, 0, 0, 0, 0];
    private const MISC_ABS = [0x0e06, 0x2e26, 0x4e46, 0x6e66, 0xaca4, 0xaea6, 0xccc4, 0xece4, 0x2c24, 0x2c24, 0x2c24, 0x8e86, 0x8e86, 0x8c84, 0x8c84, 0xcec6, 0xcec6, 0xeee6, 0xeee6, 0x0c04, 0x1c14, 0x9c64, 0x44, 0xcb00, 0xdcd4, 0xab00, 0xfc00, 0xeb00, 0x02, 0xf400, 0x0c04, 0x04, 0x0c00, 0, 0, 0, 0];
    private const MISC_XABS = [0x1e16, 0x3e36, 0x5e56, 0x7e76, 0xbcb4, 0, 0, 0, 0, 0x3c34, 0, 0, 0, 0x94, 0x8b94, 0xded6, 0xded6, 0xfef6, 0xfef6, 0, 0, 0x9e74, 0x54, 0, 0, 0xbb00, 0, 0, 0, 0, 0x1c14, 0x14, 0x1c00, 0, 0, 0, 0x9c00];
    private const MISC_YABS = [0, 0, 0, 0, 0, 0xbeb6, 0, 0, 0, 0, 0, 0x96, 0x9b96, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0xbb00, 0x9b00, 0x9e00, 0];
    private const JUMP_ABS = [0x4c00, 0x4c00, 0x5c4c00, 0x2000, 0x2000, 0x222000, 0x5c0000, 0x220000];
    private const JUMP_IND = [0x6c00, 0x6c00, 0x6c00, 0, 0x2200, 0, 0, 0];
    private const JUMP_XIND = [0, 0x7c00, 0x7c00, 0, 0x2300, 0xfc00, 0, 0];
    private const JUMP_LIND = [0, 0, 0xdc00, 0, 0, 0, 0xdc00, 0];

    private const TREE_6502 = [
        'ora' => [self::GROUP_ACCU, self::IDX_ORA],
        'and' => [self::GROUP_ACCU, self::IDX_AND],
        'eor' => [self::GROUP_ACCU, self::IDX_EOR],
        'adc' => [self::GROUP_ACCU, self::IDX_ADC],
        'sta' => [self::GROUP_ACCU, self::IDX_STA],
        'lda' => [self::GROUP_ACCU, self::IDX_LDA],
        'cmp' => [self::GROUP_ACCU, self::IDX_CMP],
        'sbc' => [self::GROUP_ACCU, self::IDX_SBC],
        'bit' => [self::GROUP_MISC, self::IDX_BIT],
        'asl' => [self::GROUP_MISC, self::IDX_ASL],
        'rol' => [self::GROUP_MISC, self::IDX_ROL],
        'lsr' => [self::GROUP_MISC, self::IDX_LSR],
        'ror' => [self::GROUP_MISC, self::IDX_ROR],
        'sty' => [self::GROUP_MISC, self::IDX_STY],
        'stx' => [self::GROUP_MISC, self::IDX_STX],
        'ldy' => [self::GROUP_MISC, self::IDX_LDY],
        'ldx' => [self::GROUP_MISC, self::IDX_LDX],
        'cpy' => [self::GROUP_MISC, self::IDX_CPY],
        'cpx' => [self::GROUP_MISC, self::IDX_CPX],
        'dec' => [self::GROUP_MISC, self::IDX_DEC],
        'inc' => [self::GROUP_MISC, self::IDX_INC],
        'bpl' => [self::GROUP_RELATIVE8, 0x10],
        'bmi' => [self::GROUP_RELATIVE8, 0x30],
        'bvc' => [self::GROUP_RELATIVE8, 0x50],
        'bvs' => [self::GROUP_RELATIVE8, 0x70],
        'bcc' => [self::GROUP_RELATIVE8, 0x90],
        'bcs' => [self::GROUP_RELATIVE8, 0xb0],
        'bne' => [self::GROUP_RELATIVE8, 0xd0],
        'beq' => [self::GROUP_RELATIVE8, 0xf0],
        'jmp' => [self::GROUP_ALLJUMPS, self::IDX_JMP],
        'jsr' => [self::GROUP_ALLJUMPS, self::IDX_JSR],
        'brk' => [self::GROUP_IMPLIEDONLY, 0x00],
        'php' => [self::GROUP_IMPLIEDONLY, 0x08],
        'clc' => [self::GROUP_IMPLIEDONLY, 0x18],
        'plp' => [self::GROUP_IMPLIEDONLY, 0x28],
        'sec' => [self::GROUP_IMPLIEDONLY, 0x38],
        'rti' => [self::GROUP_IMPLIEDONLY, 0x40],
        'pha' => [self::GROUP_IMPLIEDONLY, 0x48],
        'cli' => [self::GROUP_IMPLIEDONLY, 0x58],
        'rts' => [self::GROUP_IMPLIEDONLY, 0x60],
        'pla' => [self::GROUP_IMPLIEDONLY, 0x68],
        'sei' => [self::GROUP_IMPLIEDONLY, 0x78],
        'dey' => [self::GROUP_IMPLIEDONLY, 0x88],
        'txa' => [self::GROUP_IMPLIEDONLY, 0x8a],
        'tya' => [self::GROUP_IMPLIEDONLY, 0x98],
        'txs' => [self::GROUP_IMPLIEDONLY, 0x9a],
        'tay' => [self::GROUP_IMPLIEDONLY, 0xa8],
        'tax' => [self::GROUP_IMPLIEDONLY, 0xaa],
        'clv' => [self::GROUP_IMPLIEDONLY, 0xb8],
        'tsx' => [self::GROUP_IMPLIEDONLY, 0xba],
        'iny' => [self::GROUP_IMPLIEDONLY, 0xc8],
        'dex' => [self::GROUP_IMPLIEDONLY, 0xca],
        'cld' => [self::GROUP_IMPLIEDONLY, 0xd8],
        'inx' => [self::GROUP_IMPLIEDONLY, 0xe8],
        'nop' => [self::GROUP_IMPLIEDONLY, 0xea],
        'sed' => [self::GROUP_IMPLIEDONLY, 0xf8],
    ];
    private const TREE_6502UNDOC1 = [
        'slo' => [self::GROUP_ACCU, self::IDXuSLO],
        'rla' => [self::GROUP_ACCU, self::IDXuRLA],
        'sre' => [self::GROUP_ACCU, self::IDXuSRE],
        'rra' => [self::GROUP_ACCU, self::IDXuRRA],
        'sax' => [self::GROUP_ACCU, self::IDXuSAX],
        'lax' => [self::GROUP_ACCU, self::IDXuLAX],
        'dcp' => [self::GROUP_ACCU, self::IDXuDCP],
        'isc' => [self::GROUP_ACCU, self::IDXuISC],
        'las' => [self::GROUP_MISC, self::IDXuLAS],
        'tas' => [self::GROUP_MISC, self::IDXuTAS],
        'sha' => [self::GROUP_ACCU, self::IDXuSHA],
        'shx' => [self::GROUP_MISC, self::IDXuSHX],
        'shy' => [self::GROUP_MISC, self::IDXuSHY],
        'nop' => [self::GROUP_MISC, self::IDXuNOP],
        'dop' => [self::GROUP_MISC, self::IDXuDOP],
        'top' => [self::GROUP_MISC, self::IDXuTOP],
        'alr' => [self::GROUP_IMMEDIATEONLY, 0x4b],
        'asr' => [self::GROUP_IMMEDIATEONLY, 0x4b],
        'arr' => [self::GROUP_IMMEDIATEONLY, 0x6b],
        'ane' => [self::GROUP_IMMEDIATEONLY, 0x8b],
        'lxa' => [self::GROUP_IMMEDIATEONLY, 0xab],
        'sbx' => [self::GROUP_IMMEDIATEONLY, 0xcb],
        'jam' => [self::GROUP_IMPLIEDONLY, 0x02],
    ];
    private const TREE_6502UNDOC2A = [
        'anc' => [self::GROUP_IMMEDIATEONLY, 0x0b],
    ];
    private const TREE_6502UNDOC2B = [
        'anc' => [self::GROUP_IMMEDIATEONLY, 0x2b],
    ];
    private const TREE_C64DTV2 = [
        'bra' => [self::GROUP_RELATIVE8, 0x12],
        'sac' => [self::GROUP_IMMEDIATEONLY, 0x32],
        'sir' => [self::GROUP_IMMEDIATEONLY, 0x42],
    ];
    private const TREE_65C02 = [
        'ora' => [self::GROUP_ACCU, self::IDXcORA],
        'and' => [self::GROUP_ACCU, self::IDXcAND],
        'eor' => [self::GROUP_ACCU, self::IDXcEOR],
        'adc' => [self::GROUP_ACCU, self::IDXcADC],
        'sta' => [self::GROUP_ACCU, self::IDXcSTA],
        'lda' => [self::GROUP_ACCU, self::IDXcLDA],
        'cmp' => [self::GROUP_ACCU, self::IDXcCMP],
        'sbc' => [self::GROUP_ACCU, self::IDXcSBC],
        'jmp' => [self::GROUP_ALLJUMPS, self::IDXcJMP],
        'bit' => [self::GROUP_MISC, self::IDXcBIT],
        'dec' => [self::GROUP_MISC, self::IDXcDEC],
        'inc' => [self::GROUP_MISC, self::IDXcINC],
        'bra' => [self::GROUP_RELATIVE8, 0x80],
        'phy' => [self::GROUP_IMPLIEDONLY, 0x5a],
        'ply' => [self::GROUP_IMPLIEDONLY, 0x7a],
        'phx' => [self::GROUP_IMPLIEDONLY, 0xda],
        'plx' => [self::GROUP_IMPLIEDONLY, 0xfa],
        'tsb' => [self::GROUP_MISC, self::IDXcTSB],
        'trb' => [self::GROUP_MISC, self::IDXcTRB],
        'stz' => [self::GROUP_MISC, self::IDXcSTZ],
    ];
    private const TREE_BITMANIPS = [
        'rmb0' => [self::GROUP_ZPONLY, 0x07],
        'rmb1' => [self::GROUP_ZPONLY, 0x17],
        'rmb2' => [self::GROUP_ZPONLY, 0x27],
        'rmb3' => [self::GROUP_ZPONLY, 0x37],
        'rmb4' => [self::GROUP_ZPONLY, 0x47],
        'rmb5' => [self::GROUP_ZPONLY, 0x57],
        'rmb6' => [self::GROUP_ZPONLY, 0x67],
        'rmb7' => [self::GROUP_ZPONLY, 0x77],
        'smb0' => [self::GROUP_ZPONLY, 0x87],
        'smb1' => [self::GROUP_ZPONLY, 0x97],
        'smb2' => [self::GROUP_ZPONLY, 0xa7],
        'smb3' => [self::GROUP_ZPONLY, 0xb7],
        'smb4' => [self::GROUP_ZPONLY, 0xc7],
        'smb5' => [self::GROUP_ZPONLY, 0xd7],
        'smb6' => [self::GROUP_ZPONLY, 0xe7],
        'smb7' => [self::GROUP_ZPONLY, 0xf7],
        'bbr0' => [self::GROUP_BITBRANCH, 0x0f],
        'bbr1' => [self::GROUP_BITBRANCH, 0x1f],
        'bbr2' => [self::GROUP_BITBRANCH, 0x2f],
        'bbr3' => [self::GROUP_BITBRANCH, 0x3f],
        'bbr4' => [self::GROUP_BITBRANCH, 0x4f],
        'bbr5' => [self::GROUP_BITBRANCH, 0x5f],
        'bbr6' => [self::GROUP_BITBRANCH, 0x6f],
        'bbr7' => [self::GROUP_BITBRANCH, 0x7f],
        'bbs0' => [self::GROUP_BITBRANCH, 0x8f],
        'bbs1' => [self::GROUP_BITBRANCH, 0x9f],
        'bbs2' => [self::GROUP_BITBRANCH, 0xaf],
        'bbs3' => [self::GROUP_BITBRANCH, 0xbf],
        'bbs4' => [self::GROUP_BITBRANCH, 0xcf],
        'bbs5' => [self::GROUP_BITBRANCH, 0xdf],
        'bbs6' => [self::GROUP_BITBRANCH, 0xef],
        'bbs7' => [self::GROUP_BITBRANCH, 0xff],
    ];
    private const TREE_STP_WAI = [
        'wai' => [self::GROUP_IMPLIEDONLY, 0xcb],
        'stp' => [self::GROUP_IMPLIEDONLY, 0xdb],
    ];
    private const TREE_65816 = [
        'ldy' => [self::GROUP_MISC, self::IDX_LDY | self::IM_REGS_LENGTH],
        'ldx' => [self::GROUP_MISC, self::IDX_LDX | self::IM_REGS_LENGTH],
        'cpy' => [self::GROUP_MISC, self::IDX_CPY | self::IM_REGS_LENGTH],
        'cpx' => [self::GROUP_MISC, self::IDX_CPX | self::IM_REGS_LENGTH],
        'bit' => [self::GROUP_MISC, self::IDXcBIT | self::IM_ACCU_LENGTH],
        'ora' => [self::GROUP_ACCU, self::IDX16ORA | self::IM_ACCU_LENGTH],
        'and' => [self::GROUP_ACCU, self::IDX16AND | self::IM_ACCU_LENGTH],
        'eor' => [self::GROUP_ACCU, self::IDX16EOR | self::IM_ACCU_LENGTH],
        'adc' => [self::GROUP_ACCU, self::IDX16ADC | self::IM_ACCU_LENGTH],
        'sta' => [self::GROUP_ACCU, self::IDX16STA],
        'lda' => [self::GROUP_ACCU, self::IDX16LDA | self::IM_ACCU_LENGTH],
        'cmp' => [self::GROUP_ACCU, self::IDX16CMP | self::IM_ACCU_LENGTH],
        'sbc' => [self::GROUP_ACCU, self::IDX16SBC | self::IM_ACCU_LENGTH],
        'jmp' => [self::GROUP_ALLJUMPS, self::IDX16JMP],
        'jsr' => [self::GROUP_ALLJUMPS, self::IDX16JSR],
        'pei' => [self::GROUP_ACCU, self::IDX16PEI],
        'jml' => [self::GROUP_ALLJUMPS, self::IDX16JML],
        'jsl' => [self::GROUP_ALLJUMPS, self::IDX16JSL],
        'mvp' => [self::GROUP_BOTHMOVES, 0x44],
        'mvn' => [self::GROUP_BOTHMOVES, 0x54],
        'per' => [self::GROUP_REL16_3, 0x62],
        'brl' => [self::GROUP_REL16_3, 0x82],
        'cop' => [self::GROUP_MISC, self::IDX16COP],
        'pea' => [self::GROUP_MISC, self::IDX16PEA],
        'rep' => [self::GROUP_IMMEDIATEONLY, 0xc2],
        'sep' => [self::GROUP_IMMEDIATEONLY, 0xe2],
        'phd' => [self::GROUP_IMPLIEDONLY, 0x0b],
        'tcs' => [self::GROUP_IMPLIEDONLY, 0x1b],
        'pld' => [self::GROUP_IMPLIEDONLY, 0x2b],
        'tsc' => [self::GROUP_IMPLIEDONLY, 0x3b],
        'phk' => [self::GROUP_IMPLIEDONLY, 0x4b],
        'tcd' => [self::GROUP_IMPLIEDONLY, 0x5b],
        'rtl' => [self::GROUP_IMPLIEDONLY, 0x6b],
        'tdc' => [self::GROUP_IMPLIEDONLY, 0x7b],
        'phb' => [self::GROUP_IMPLIEDONLY, 0x8b],
        'txy' => [self::GROUP_IMPLIEDONLY, 0x9b],
        'plb' => [self::GROUP_IMPLIEDONLY, 0xab],
        'tyx' => [self::GROUP_IMPLIEDONLY, 0xbb],
        'xba' => [self::GROUP_IMPLIEDONLY, 0xeb],
        'xce' => [self::GROUP_IMPLIEDONLY, 0xfb],
        'wdm' => [self::GROUP_IMPLIEDONLY, 0x42],
    ];
    private const TREE_65CE02 = [
        'ora' => [self::GROUP_ACCU, self::IDXeORA],
        'and' => [self::GROUP_ACCU, self::IDXeAND],
        'eor' => [self::GROUP_ACCU, self::IDXeEOR],
        'adc' => [self::GROUP_ACCU, self::IDXeADC],
        'sta' => [self::GROUP_ACCU, self::IDXeSTA],
        'lda' => [self::GROUP_ACCU, self::IDXeLDA],
        'cmp' => [self::GROUP_ACCU, self::IDXeCMP],
        'sbc' => [self::GROUP_ACCU, self::IDXeSBC],
        'jsr' => [self::GROUP_ALLJUMPS, self::IDXeJSR],
        'stx' => [self::GROUP_MISC, self::IDXeSTX],
        'sty' => [self::GROUP_MISC, self::IDXeSTY],
        'bpl' => [self::GROUP_REL8OR16, 0x10],
        'bmi' => [self::GROUP_REL8OR16, 0x30],
        'bvc' => [self::GROUP_REL8OR16, 0x50],
        'bvs' => [self::GROUP_REL8OR16, 0x70],
        'bra' => [self::GROUP_REL8OR16, 0x80],
        'bru' => [self::GROUP_REL8OR16, 0x80],
        'bcc' => [self::GROUP_REL8OR16, 0x90],
        'bcs' => [self::GROUP_REL8OR16, 0xb0],
        'bne' => [self::GROUP_REL8OR16, 0xd0],
        'beq' => [self::GROUP_REL8OR16, 0xf0],
        'bsr' => [self::GROUP_REL16_2, 0x63],
        'lbpl' => [self::GROUP_REL16_2, 0x13],
        'lbmi' => [self::GROUP_REL16_2, 0x33],
        'lbvc' => [self::GROUP_REL16_2, 0x53],
        'lbvs' => [self::GROUP_REL16_2, 0x73],
        'lbra' => [self::GROUP_REL16_2, 0x83],
        'lbru' => [self::GROUP_REL16_2, 0x83],
        'lbcc' => [self::GROUP_REL16_2, 0x93],
        'lbcs' => [self::GROUP_REL16_2, 0xb3],
        'lbne' => [self::GROUP_REL16_2, 0xd3],
        'lbeq' => [self::GROUP_REL16_2, 0xf3],
        'asr' => [self::GROUP_MISC, self::IDXeASR],
        'asw' => [self::GROUP_MISC, self::IDXeASW],
        'cpz' => [self::GROUP_MISC, self::IDXeCPZ],
        'dew' => [self::GROUP_ZPONLY, 0xc3],
        'inw' => [self::GROUP_ZPONLY, 0xe3],
        'ldz' => [self::GROUP_MISC, self::IDXeLDZ],
        'phw' => [self::GROUP_MISC, self::IDXePHW | self::IM_FORCE16],
        'row' => [self::GROUP_MISC, self::IDXeROW],
        'rtn' => [self::GROUP_IMMEDIATEONLY, 0x62],
        'cle' => [self::GROUP_IMPLIEDONLY, 0x02],
        'see' => [self::GROUP_IMPLIEDONLY, 0x03],
        'inz' => [self::GROUP_IMPLIEDONLY, 0x1b],
        'dez' => [self::GROUP_IMPLIEDONLY, 0x3b],
        'neg' => [self::GROUP_IMPLIEDONLY, 0x42],
        'tsy' => [self::GROUP_IMPLIEDONLY, 0x0b],
        'tys' => [self::GROUP_IMPLIEDONLY, 0x2b],
        'taz' => [self::GROUP_IMPLIEDONLY, 0x4b],
        'tab' => [self::GROUP_IMPLIEDONLY, 0x5b],
        'tza' => [self::GROUP_IMPLIEDONLY, 0x6b],
        'tba' => [self::GROUP_IMPLIEDONLY, 0x7b],
        'phz' => [self::GROUP_IMPLIEDONLY, 0xdb],
        'plz' => [self::GROUP_IMPLIEDONLY, 0xfb],
    ];
    private const TREE_AUG = [
        'aug' => [self::GROUP_IMPLIEDONLY, 0x5c],
    ];
    private const TREE_MAP_EOM = [
        'map' => [self::GROUP_IMPLIEDONLY, 0x5c],
        'eom' => [self::GROUP_IMPLIEDONLY, 0xea],
    ];
    private const TREE_M65 = [
        'lda' => [self::GROUP_ACCU, self::IDXmLDA | self::LI_PREFIX_NOP],
        'sta' => [self::GROUP_ACCU, self::IDXmSTA | self::LI_PREFIX_NOP],
        'cmp' => [self::GROUP_ACCU, self::IDXmCMP | self::LI_PREFIX_NOP],
        'adc' => [self::GROUP_ACCU, self::IDXmADC | self::LI_PREFIX_NOP],
        'sbc' => [self::GROUP_ACCU, self::IDXmSBC | self::LI_PREFIX_NOP],
        'and' => [self::GROUP_ACCU, self::IDXmAND | self::LI_PREFIX_NOP],
        'eor' => [self::GROUP_ACCU, self::IDXmEOR | self::LI_PREFIX_NOP],
        'ora' => [self::GROUP_ACCU, self::IDXmORA | self::LI_PREFIX_NOP],
        'ldq' => [self::GROUP_ACCU, self::IDXmLDQ  | self::PREFIX_NEGNEG | self::LI_PREFIX_NOP],
        'stq' => [self::GROUP_ACCU, self::IDXmSTQ  | self::PREFIX_NEGNEG | self::LI_PREFIX_NOP],
        'cpq' => [self::GROUP_ACCU, self::IDXmCPQ  | self::PREFIX_NEGNEG | self::LI_PREFIX_NOP],
        'cmpq' => [self::GROUP_ACCU, self::IDXmCPQ  | self::PREFIX_NEGNEG | self::LI_PREFIX_NOP],
        'adcq' => [self::GROUP_ACCU, self::IDXmADCQ | self::PREFIX_NEGNEG | self::LI_PREFIX_NOP],
        'sbcq' => [self::GROUP_ACCU, self::IDXmSBCQ | self::PREFIX_NEGNEG | self::LI_PREFIX_NOP],
        'andq' => [self::GROUP_ACCU, self::IDXmANDQ | self::PREFIX_NEGNEG | self::LI_PREFIX_NOP],
        'eorq' => [self::GROUP_ACCU, self::IDXmEORQ | self::PREFIX_NEGNEG | self::LI_PREFIX_NOP],
        'orq' => [self::GROUP_ACCU, self::IDXmORQ  | self::PREFIX_NEGNEG | self::LI_PREFIX_NOP],
        'aslq' => [self::GROUP_MISC, self::IDX_ASL  | self::PREFIX_NEGNEG],
        'lsrq' => [self::GROUP_MISC, self::IDX_LSR  | self::PREFIX_NEGNEG],
        'rolq' => [self::GROUP_MISC, self::IDX_ROL  | self::PREFIX_NEGNEG],
        'rorq' => [self::GROUP_MISC, self::IDX_ROR  | self::PREFIX_NEGNEG],
        'inq' => [self::GROUP_MISC, self::IDXcINC  | self::PREFIX_NEGNEG],
        'deq' => [self::GROUP_MISC, self::IDXcDEC  | self::PREFIX_NEGNEG],
        'bitq' => [self::GROUP_MISC, self::IDXmBITQ | self::PREFIX_NEGNEG],
        'asrq' => [self::GROUP_MISC, self::IDXeASR  | self::PREFIX_NEGNEG],
        'nop' => [self::GROUP_PREFIX, 0xea],
    ];

    public function __construct(Engine $e)
    {
        $this->e = $e;
    }

    /**
     * @return array<string, array{int, int}>
     */
    private function tree(string $name): array
    {
        switch ($name) {
            case '6502':
                return self::TREE_6502;
            case '6502undoc1':
                return self::TREE_6502UNDOC1;
            case 'UNDOC2':
                return $this->e->dialect >= Engine::V0_95_2 ? self::TREE_6502UNDOC2A : self::TREE_6502UNDOC2B;
            case 'c64dtv2':
                return self::TREE_C64DTV2;
            case '65c02':
                return self::TREE_65C02;
            case 'bitmanips':
                return self::TREE_BITMANIPS;
            case 'stp_wai':
                return self::TREE_STP_WAI;
            case '65816':
                return self::TREE_65816;
            case '65ce02':
                return self::TREE_65CE02;
            case 'aug':
                return self::TREE_AUG;
            case 'map_eom':
                return self::TREE_MAP_EOM;
            case 'm65':
                return self::TREE_M65;
            default:
                return [];
        }
    }

    /**
     * Check whether keyword in dynabuf is a mnemonic of the current CPU;
     * if so, assemble it.
     */
    public function keywordIsMnemonic(int $length): bool
    {
        [$lengths, $trees] = self::CPU_TREES[$this->e->cpu->mnemonics];
        if (!in_array($length, $lengths, true)) {
            return false;
        }

        $name = Input::toLower($this->e->dyna);
        foreach ($trees as $tree) {
            $entry = $this->tree($tree)[$name] ?? null;
            if ($entry !== null) {
                $this->assemble($entry[0], $entry[1]);

                return true;
            }
        }

        return false;
    }

    private function assemble(int $group, int $value): void
    {
        $code = $value & self::CODEMASK;
        $flags = $value & self::FLAGSMASK;
        if (($flags & self::PREFIX_NEGNEG) !== 0) {
            $this->e->out->byte(0x42);
            $this->e->out->byte(0x42);
        }

        switch ($group) {
            case self::GROUP_ACCU:
                $parseError = $this->groupMain($code, $flags);
                break;
            case self::GROUP_MISC:
                $parseError = $this->groupMisc($code, $flags & self::IMMASK);
                break;
            case self::GROUP_ALLJUMPS:
                $parseError = $this->groupJump($code);
                break;
            case self::GROUP_IMPLIEDONLY:
                $parseError = $this->groupOnlyImpliedAddressing($code);
                break;
            case self::GROUP_IMMEDIATEONLY:
                $parseError = $this->groupOnlyImmediateAddressing($code);
                break;
            case self::GROUP_RELATIVE8:
                $parseError = $this->groupStdBranches($code);
                break;
            case self::GROUP_BITBRANCH:
                $parseError = $this->groupBbrBbs($code);
                break;
            case self::GROUP_REL16_2:
                $parseError = $this->groupRelative16($code, 2);
                break;
            case self::GROUP_REL16_3:
                $parseError = $this->groupRelative16($code, 3);
                break;
            case self::GROUP_REL8OR16:
                $parseError = $this->e->dialect >= Engine::V0_98
                    ? $this->groupRelative8or16($code, $code + 3)
                    : $this->groupStdBranches($code);
                break;
            case self::GROUP_BOTHMOVES:
                $parseError = $this->groupMvnMvp($code);
                break;
            case self::GROUP_ZPONLY:
                $parseError = $this->groupOnlyZp($code);
                break;
            case self::GROUP_PREFIX:
                $parseError = $this->groupPrefix($code);
                break;
            default:
                $parseError = $this->e->bug('IllegalGroupIndex');
                break;
        }
        if ($parseError) {
            $this->e->in->skipRemainder();
        } else {
            $this->e->in->ensureEos();
        }
    }

    /**
     * Parse index (",s", ",x", ...). Returns true on parse error.
     *
     * @phpstan-impure
     */
    private function getIndex(int &$target, int $shift): bool
    {
        $in = $this->e->in;
        if (!$in->acceptComma()) {
            $target |= self::INDEX_NONE << $shift;

            return false;
        }

        switch ($in->gb) {
            case 0x73:
            case 0x53:
                $in->getByte();
                if ($in->gb === 0x70 || $in->gb === 0x50) {
                    $in->getByte();
                }

                $in->skipSpace();
                $target |= self::INDEX_S << $shift;

                break;
            case 0x78:
            case 0x58:
                $in->nextAndSkipSpace();
                $target |= self::INDEX_X << $shift;

                break;
            case 0x79:
            case 0x59:
                $in->nextAndSkipSpace();
                $target |= self::INDEX_Y << $shift;

                break;
            case 0x7A:
            case 0x5A:
                $in->nextAndSkipSpace();
                $target |= self::INDEX_Z << $shift;

                break;
            default:
                $this->e->throwError('Expected index register after comma.');

                return true;
        }

        return false;
    }

    /**
     * Read integer argument. Returns null on parse error.
     *
     * @phpstan-impure
     */
    private function getIntArg(bool $complainAboutIndirect): ?Num
    {
        $result = $this->e->alu->addrModeInt(0);
        if ($result === null) {
            return null;
        }

        if ($result[2] && $complainAboutIndirect) {
            $this->e->throwFinalpassWarning('There are unneeded parentheses, you know indirect addressing is impossible here, right?');
        }

        return $result[0];
    }

    private function wantNonAddr(Num $result): void
    {
        if ($this->e->warnOnTypeMismatch && $result->ntype !== Num::UNDEFINED && $result->refs !== 0) {
            $this->e->throwFinalpassWarning('Wrong type - expected integer.');
        }
    }

    public function wantAddr(Num $result): void
    {
        if ($this->e->warnOnTypeMismatch && $result->ntype !== Num::UNDEFINED && $result->refs !== 1) {
            $this->e->throwFinalpassWarning('Wrong type - expected address.');
        }
    }

    /**
     * Detect addressing mode and, if not implied, read argument.
     *
     * @return array{int, Num}|null
     *
     * @phpstan-impure
     */
    private function getAddrMode(): ?array
    {
        $in = $this->e->in;
        $bits = 0;
        $result = Num::undefined(0);
        $in->skipSpace();
        switch ($in->gb) {
            case Input::EOS:
                $bits = self::AMB_IMPLIED;

                break;
            case 0x23:	// '#'
                $in->getByte();
                $bits = self::AMB_IMMEDIATE;
                $result = $this->getIntArg(false);
                if (!$result instanceof \AcmePhp\Internal\Value\Num) {
                    return null;
                }

                $this->wantNonAddr($result);

                break;
            case 0x5B:	// '['
                $in->getByte();
                $result = $this->getIntArg(false);
                if (!$result instanceof \AcmePhp\Internal\Value\Num) {
                    return null;
                }

                $this->wantAddr($result);
                if (!$in->expect(0x5D)) {
                    return null;
                }

                $bits = self::AMB_LONGINDIRECT;
                if ($this->getIndex($bits, self::AMB_INDEX_SHIFT)) {
                    return null;
                }

                break;
            default:
                $arg = $this->e->alu->addrModeInt(1);
                if ($arg === null) {
                    return null;
                }

                [$result, $openParentheses, $isParenthesized] = $arg;
                $this->wantAddr($result);
                if ($isParenthesized) {
                    $bits |= self::AMB_INDIRECT;
                }

                if ($openParentheses !== 0) {
                    if ($this->getIndex($bits, self::AMB_PREINDEX_SHIFT)) {
                        return null;
                    }

                    if (!$in->expect(0x29)) {
                        return null;
                    }
                }

                if ($this->getIndex($bits, self::AMB_INDEX_SHIFT)) {
                    return null;
                }
        }

        return [$bits, $result];
    }

    private function checkOversize(int $sizeBit, Num $argument): void
    {
        if ($argument->ntype === Num::UNDEFINED) {
            return;
        }

        $value = $argument->intVal();
        if ($sizeBit === Num::FORCES_16) {
            if ($value <= 255 && $value >= -128) {
                $this->e->throwFinalpassWarning(self::OVERSIZED_ADDRMODE);
            }
        } elseif ($value <= 65535 && $value >= -32768) {
            $this->e->throwFinalpassWarning(self::OVERSIZED_ADDRMODE);
        }
    }

    /**
     * Returns force bit matching number of parameter bytes, 0 on error.
     *
     * @phpstan-impure
     */
    private function calcArgSize(int $forceBit, Num $argument, int $addressingModes): int
    {
        if ($addressingModes === 0) {
            $this->e->throwError(self::ILLEGAL_COMBINATION);

            return 0;
        }

        if ($forceBit !== 0) {
            if (($addressingModes & $forceBit) !== 0) {
                return $forceBit;
            }

            $this->e->throwError('CPU does not support this postfix for this mnemonic.');

            return 0;
        }

        if (($argument->flags & Num::FORCEBITS) !== 0) {
            if ((Num::FORCES_8 & $addressingModes & $argument->flags) !== 0) {
                return Num::FORCES_8;
            }

            if ((Num::FORCES_16 & $addressingModes & $argument->flags) !== 0) {
                return Num::FORCES_16;
            }

            if ((Num::FORCES_24 & $addressingModes) !== 0) {
                return Num::FORCES_24;
            }

            $this->e->throwError(Engine::NUMBER_OUT_OF_RANGE);

            return 0;
        }

        if (in_array($addressingModes, [Num::FORCES_8, Num::FORCES_16, Num::FORCES_24], true)) {
            return $addressingModes;
        }

        $value = $argument->intVal();
        if ($this->e->dialect >= Engine::V0_98) {
            if ($argument->ntype === Num::UNDEFINED) {
                $value = 0;
            }
        } elseif (($argument->flags & Num::EVER_UNDEFINED) !== 0) {
            if (($addressingModes & Num::FORCES_8) !== 0 && ($argument->flags & Num::FITS_BYTE) !== 0) {
                return Num::FORCES_8;
            }

            if ((Num::FORCES_16 & $addressingModes) !== 0) {
                $this->checkOversize(Num::FORCES_16, $argument);

                return Num::FORCES_16;
            }

            if ((Num::FORCES_24 & $addressingModes) !== 0) {
                $this->checkOversize(Num::FORCES_24, $argument);

                return Num::FORCES_24;
            }

            return Num::FORCES_8;
        }

        if ($value < 0) {
            $this->e->countOrThrowValueError('Negative value - cannot choose addressing mode.');

            return 0;
        }

        if (($addressingModes & Num::FORCES_8) !== 0 && $value < 256) {
            return Num::FORCES_8;
        }

        if (($addressingModes & Num::FORCES_16) !== 0 && $value < 65536) {
            return Num::FORCES_16;
        }

        if (($addressingModes & Num::FORCES_24) !== 0) {
            return Num::FORCES_24;
        }

        $this->e->countOrThrowValueError(Engine::NUMBER_OUT_OF_RANGE);

        return 0;
    }

    private function groupOnlyImpliedAddressing(int $opcode): bool
    {
        if ($opcode === 0xF8 && ($this->e->cpu->flags & CpuType::DECIMALSUBTRACTBUGGY) !== 0) {
            $this->e->throwFinalpassWarning('Found SED instruction for CPU with known decimal SBC bug.');
        }

        $this->e->out->byte($opcode);

        return false;
    }

    /**
     * Set addressing mode bits depending on existing opcodes, calculate
     * argument size and output opcode and argument.
     */
    private function makeInstruction(int $forceBit, Num $result, int $opcodes): void
    {
        $modes = 0;
        if (($opcodes & 0x0000FF) !== 0) {
            $modes |= self::MAYBE_1;
        }

        if (($opcodes & 0x00FF00) !== 0) {
            $modes |= self::MAYBE_2;
        }

        if (($opcodes & 0xFF0000) !== 0) {
            $modes |= self::MAYBE_3;
        }

        switch ($this->calcArgSize($forceBit, $result, $modes)) {
            case Num::FORCES_8:
                $this->e->out->byte($opcodes & 255);
                $this->e->output8($result->intVal());

                break;
            case Num::FORCES_16:
                $this->e->out->byte(($opcodes >> 8) & 255);
                $this->e->outputLe16($result->intVal());

                break;
            case Num::FORCES_24:
                $this->e->out->byte(($opcodes >> 16) & 255);
                $this->e->outputLe24($result->intVal());

                break;
        }
    }

    /**
     * Opcodes for immediate addressing, depending on register length.
     */
    private function immOps(int &$forceBit, int $opcode, int $immediateMode): int
    {
        switch ($immediateMode) {
            case self::IM_FORCE8:
                return $opcode;
            case self::IM_FORCE16:
                return $opcode << 8;
            case self::IM_ACCU_LENGTH:
                $longRegister = $this->e->cpuAIsLong;

                break;
            case self::IM_REGS_LENGTH:
                $longRegister = $this->e->cpuXyAreLong;

                break;
            default:
                $this->e->bug('IllegalImmediateMode');
        }

        if (($this->e->cpu->flags & CpuType::SUPPORTSLONGREGS) === 0) {
            return $opcode;
        }

        if ($forceBit === 0) {
            $forceBit = $longRegister ? Num::FORCES_16 : Num::FORCES_8;
        }

        return ($opcode << 8) | $opcode;
    }

    private function checkZpWraparound(Num $result): void
    {
        if ($result->ntype === Num::INT && $result->intVal() === 0xFF && ($this->e->cpu->flags & CpuType::WARN_ABOUT_FF_PTR) !== 0) {
            $this->e->throwFinalpassWarning('Zeropage pointer wraps around from $ff to $00');
        }
    }

    /**
     * ADC, AND, CMP, EOR, LDA, ORA, SBC, STA, plus PEI.
     */
    private function groupMain(int $index, int $flags): bool
    {
        $forceBit = $this->e->getForceBit();
        $mode = $this->getAddrMode();
        if ($mode === null) {
            return true;
        }

        [$addrMode, $result] = $mode;
        switch ($addrMode) {
            case self::IMMEDIATE_ADDRESSING:
                $opcodes = $this->immOps($forceBit, self::ACCU_IMM[$index], $flags & self::IMMASK);
                $this->makeInstruction($forceBit, $result, $opcodes);

                break;
            case self::ABSOLUTE_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_ABS[$index]);

                break;
            case self::X_INDEXED_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_XABS[$index]);

                break;
            case self::Y_INDEXED_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_YABS[$index]);

                break;
            case self::STACK_INDEXED_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_SABS8[$index]);

                break;
            case self::X_INDEXED_INDIRECT_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_XIND8[$index]);

                break;
            case self::INDIRECT_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_IND8[$index]);
                $this->checkZpWraparound($result);

                break;
            case self::INDIRECT_Y_INDEXED_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_INDY8[$index]);
                $this->checkZpWraparound($result);

                break;
            case self::INDIRECT_Z_INDEXED_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_INDZ8[$index]);
                $this->checkZpWraparound($result);

                break;
            case self::LONG_INDIRECT_ADDRESSING:
                if (($flags & self::LI_PREFIX_NOP) !== 0) {
                    $this->e->out->byte(0xEA);
                }

                $this->makeInstruction($forceBit, $result, self::ACCU_LIND8[$index]);

                break;
            case self::LONG_INDIRECT_Y_INDEXED_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_LINDY8[$index]);

                break;
            case self::STACK_INDEXED_INDIRECT_Y_INDEXED_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::ACCU_SINDY8[$index]);

                break;
            case self::LONG_INDIRECT_Z_INDEXED_ADDRESSING:
                if (($flags & self::LI_PREFIX_NOP) !== 0) {
                    $this->e->out->byte(0xEA);
                }

                $this->makeInstruction($forceBit, $result, self::ACCU_LINDZ8[$index]);

                break;
            default:
                $this->e->throwError(self::ILLEGAL_COMBINATION);
        }

        return false;
    }

    private function groupMisc(int $index, int $immediateMode): bool
    {
        $forceBit = $this->e->getForceBit();
        $mode = $this->getAddrMode();
        if ($mode === null) {
            return true;
        }

        [$addrMode, $result] = $mode;
        switch ($addrMode) {
            case self::IMPLIED_ADDRESSING:
                if (self::MISC_IMPL[$index] !== 0) {
                    $this->e->out->byte(self::MISC_IMPL[$index]);
                } else {
                    $this->e->throwError(self::ILLEGAL_COMBINATION);
                }

                break;
            case self::IMMEDIATE_ADDRESSING:
                $opcodes = $this->immOps($forceBit, self::MISC_IMM[$index], $immediateMode);
                $this->makeInstruction($forceBit, $result, $opcodes);

                break;
            case self::ABSOLUTE_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::MISC_ABS[$index]);

                break;
            case self::X_INDEXED_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::MISC_XABS[$index]);

                break;
            case self::Y_INDEXED_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::MISC_YABS[$index]);

                break;
            default:
                $this->e->throwError(self::ILLEGAL_COMBINATION);
        }

        return false;
    }

    private function groupOnlyImmediateAddressing(int $opcode): bool
    {
        $forceBit = $this->e->getForceBit();
        $mode = $this->getAddrMode();
        if ($mode === null) {
            return true;
        }

        [$addrMode, $result] = $mode;
        if ($addrMode === self::IMMEDIATE_ADDRESSING) {
            $this->makeInstruction($forceBit, $result, $opcode);
            if (($this->e->cpu->flags & CpuType::B8_AND_AB_NEED_0_ARG) !== 0
                && $result->ntype === Num::INT
                && $result->intVal() !== 0) {
                if ($opcode === 0x8B) {
                    $this->e->throwFinalpassWarning('Assembling unstable ANE #NONZERO instruction');
                } elseif ($opcode === 0xAB) {
                    $this->e->throwFinalpassWarning('Assembling unstable LXA #NONZERO instruction');
                }
            }
        } else {
            $this->e->throwError(self::ILLEGAL_COMBINATION);
        }

        return false;
    }

    /**
     * Offset for relative addressing. Returns null if undefined or not in bank.
     *
     * @phpstan-impure
     */
    private function relativeGetOffset(int $preoffset, Num $target): ?int
    {
        if ($target->ntype !== Num::INT) {
            return null;
        }

        $this->wantAddr($target);
        $value = $target->intVal();
        if (($value | 0xFFFF) !== 0xFFFF) {
            $this->e->countOrThrowValueError(sprintf('Target not in bank (0x%x).', $value));

            return null;
        }

        $pc = $this->e->out->programCounterValue();
        $offset = ($value - ($pc + $preoffset)) & 0xFFFF;
        if (($offset & 0x8000) !== 0) {
            $offset -= 0x10000;
        }

        return $offset;
    }

    private function relativeOutOfRange(int $offset): void
    {
        $this->e->countOrThrowValueError(sprintf(
            'Target out of range (%d; %d too far).',
            $offset,
            $offset < -128 ? -128 - $offset : $offset - 127,
        ));
    }

    private function groupStdBranches(int $opcode): bool
    {
        $target = $this->getIntArg(true);
        if (!$target instanceof \AcmePhp\Internal\Value\Num) {
            return true;
        }

        $offset = $this->relativeGetOffset(2, $target);
        if ($offset !== null && ($offset < -128 || $offset > 127)) {
            $this->relativeOutOfRange($offset);
        }

        $this->e->out->byte($opcode);
        $this->e->out->byte($offset ?? 0);

        return false;
    }

    private function groupBbrBbs(int $opcode): bool
    {
        $zpmem = $this->getIntArg(true);
        if (!$zpmem instanceof \AcmePhp\Internal\Value\Num) {
            return true;
        }

        $this->wantAddr($zpmem);
        if (!$this->e->in->expect(0x2C)) {
            return true;
        }

        $target = $this->getIntArg(true);
        if (!$target instanceof \AcmePhp\Internal\Value\Num) {
            return true;
        }

        $offset = $this->relativeGetOffset(3, $target);
        if ($offset !== null && ($offset < -128 || $offset > 127)) {
            $this->relativeOutOfRange($offset);
        }

        $this->e->out->byte($opcode);
        $this->e->out->byte($zpmem->intVal());
        $this->e->out->byte($offset ?? 0);

        return false;
    }

    private function groupRelative16(int $opcode, int $preoffset): bool
    {
        $target = $this->getIntArg(true);
        if (!$target instanceof \AcmePhp\Internal\Value\Num) {
            return true;
        }

        $offset = $this->relativeGetOffset($preoffset, $target);
        $this->e->out->byte($opcode);
        $this->e->outputLe16($offset ?? 0);

        return false;
    }

    private function groupRelative8or16(int $opcode8, int $opcode16): bool
    {
        $target = $this->getIntArg(true);
        if (!$target instanceof \AcmePhp\Internal\Value\Num) {
            return true;
        }

        $offset = $this->relativeGetOffset(2, $target);
        if ($offset !== null && ($offset < -128 || $offset > 127)) {
            $this->e->out->byte($opcode16);
            $this->e->outputLe16($offset);
        } else {
            $this->e->out->byte($opcode8);
            $this->e->out->byte($offset ?? 0);
        }

        return false;
    }

    private function groupMvnMvp(int $opcode): bool
    {
        $in = $this->e->in;
        $unmatchedHash = false;
        $in->skipSpace();
        if ($in->gb === 0x23) {
            $in->getByte();
            $unmatchedHash = true;
        }

        $source = $this->getIntArg(true);
        if (!$source instanceof \AcmePhp\Internal\Value\Num) {
            return true;
        }

        $this->wantNonAddr($source);
        if (!$in->expect(0x2C)) {
            return true;
        }

        $in->skipSpace();
        if ($in->gb === 0x23) {
            $in->getByte();
            $unmatchedHash = !$unmatchedHash;
        }

        $target = $this->getIntArg(true);
        if (!$target instanceof \AcmePhp\Internal\Value\Num) {
            return true;
        }

        $this->wantNonAddr($target);
        $this->e->out->byte($opcode);
        $this->e->output8($target->intVal());
        $this->e->output8($source->intVal());
        if ($unmatchedHash) {
            $this->e->throwError(Engine::SYNTAX);
        }

        return false;
    }

    private function groupOnlyZp(int $opcode): bool
    {
        $target = $this->getIntArg(true);
        if (!$target instanceof \AcmePhp\Internal\Value\Num) {
            return true;
        }

        $this->wantAddr($target);
        $this->e->out->byte($opcode);
        $this->e->output8($target->intVal());

        return false;
    }

    private function groupPrefix(int $opcode): bool
    {
        $this->e->throwError(sprintf('The chosen CPU uses opcode 0x%02x as a prefix code, do not use this mnemonic!', $opcode));

        return false;
    }

    private function groupJump(int $index): bool
    {
        $forceBit = $this->e->getForceBit();
        $mode = $this->getAddrMode();
        if ($mode === null) {
            return true;
        }

        [$addrMode, $result] = $mode;
        switch ($addrMode) {
            case self::ABSOLUTE_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::JUMP_ABS[$index]);

                break;
            case self::INDIRECT_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::JUMP_IND[$index]);
                if ($result->ntype === Num::INT
                    && ($result->intVal() & 0xFF) === 0xFF
                    && ($this->e->cpu->flags & CpuType::INDIRECTJMPBUGGY) !== 0) {
                    $this->e->throwFinalpassWarning('Assembling buggy JMP($xxff) instruction');
                }

                break;
            case self::X_INDEXED_INDIRECT_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::JUMP_XIND[$index]);

                break;
            case self::LONG_INDIRECT_ADDRESSING:
                $this->makeInstruction($forceBit, $result, self::JUMP_LIND[$index]);

                break;
            default:
                $this->e->throwError(self::ILLEGAL_COMBINATION);
        }

        return false;
    }
}
